<?php

namespace App\Scheduling\Import;

use App\Academic\Enums\RoomType;
use App\Academic\FacilityNames;
use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Academic\RoomCodes;
use App\Gis\Models\Zone;
use App\Scheduling\ClassData;
use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Enums\Delivery;
use App\Scheduling\Models\ScheduleRules;
use App\Scheduling\WeekText;
use App\Support\SimilarNames;
use App\Support\Table\Table;
use App\Support\Text;
use App\Validation\Weeks;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Says what each line of a file means, or what is wrong with it. This saves
 * nothing.
 */
final class ScheduleFileCheck
{
    /** From Monday, as in the template. */
    private const array DAYS = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];

    private ScheduleRules $rules;

    private FileNames $names;

    private FacilityNames $facilities;

    private RoomCodes $rooms;

    /** @var array<string, Zone> By their label in lowercase */
    private array $zones;

    /** @var array<array-key, array{string, int}> The first name of each course and its line, by the code in capitals */
    private array $courseNames;

    /** @var array<string, int> The line that already says this */
    private array $lines;

    /** @var array<string, non-empty-list<int>> The lines of one course, at one time and in one place */
    private array $together;

    /** @var array<int, list<string>> By line */
    private array $notes;

    public function handle(Table $file, Term $term): ScheduleFileReport
    {
        $this->rules = ScheduleRules::current();
        $this->names = new FileNames($term);
        $this->facilities = new FacilityNames;
        $this->rooms = RoomCodes::inUse();
        $this->zones = Zone::with('campus')->orderBy('id')->get()->keyBy(fn (Zone $zone): string => Str::lower($zone->label()))->all();
        $this->courseNames = $this->lines = $this->together = $this->notes = [];

        foreach ($file->rows as $line => $cells) {
            $name = Text::clean($cells['nama_mk']);
            if ($name !== '') {
                $this->courseNames[Str::upper(Text::clean($cells['kode_mk']))] ??= [$name, $line];
            }
        }

        $rows = [];
        foreach ($file->rows as $line => $cells) {
            $rows[] = $this->row($line, new Cells($cells));
        }
        $this->noteJointClasses();

        return new ScheduleFileReport($rows, $this->names, $this->facilities->new, $this->notes);
    }

    private function row(int $line, Cells $cells): ScheduleFileRow
    {
        $code = $cells->text('kode_mk', longest: 20);
        $course = $this->course($line, $cells);
        $kind = $this->kind($cells);
        $units = $cells->number('sks', 1, 12);
        $groups = $this->groups($cells);
        $size = $cells->number('peserta', 1, 5000);
        $weeks = $this->weeks($cells);
        $lecturers = $this->lecturers($cells, $weeks);
        [$day, $start, $minutes] = $this->time($line, $cells, $kind, $units);
        [$delivery, $room, $zone] = $this->place($cells);
        $roomTypes = $this->roomTypes($cells);
        $facilities = $this->facilities($cells);

        $same = $this->lines[$cells->content()] ??= $line;
        if ($same !== $line) {
            $cells->refuse('kode_mk', __('schedules.cell_same_row', ['line' => $same]));
        }

        if ($cells->mistakes() !== [] || $kind === null || $minutes === null) {
            return new ScheduleFileRow($line, $code, $cells->mistakes());
        }

        $class = new ClassData(
            course: $course,
            kind: $kind,
            units: $units,
            minutes: $minutes,
            size: $size,
            groups: $groups,
            lecturers: $lecturers,
            day: $day,
            start: $start,
            delivery: $delivery,
            roomId: $room,
            zoneId: $zone,
            roomTypes: $roomTypes,
            facilities: $facilities,
            weeks: $weeks,
        );
        $this->remember($line, $class);

        return new ScheduleFileRow($line, $code, class: $class);
    }

    /** A course has to have a name, but one line with it is enough. */
    private function course(int $line, Cells $cells): Course
    {
        $code = $cells->text('kode_mk');
        $name = $cells->text('nama_mk', longest: 150);
        $known = $this->names->course($code);
        [$first, $firstLine] = $this->courseNames[Str::upper($code)] ?? [$known->name ?? '', $line];

        if ($code === '') {
            $cells->refuse('kode_mk', __('import.cell_required'));
        }

        if ($first === '') {
            $cells->refuse('nama_mk', __('import.cell_required'));
        } elseif ($name !== '' && Str::lower($name) !== Str::lower($first)) {
            $cells->refuse('nama_mk', __('schedules.cell_course_name', ['line' => $firstLine, 'code' => $code, 'name' => $first]));
        }

        if ($known !== null && $known->exists && $firstLine === $line && Str::lower($known->name) !== Str::lower($first)) {
            $this->notes[$line][] = __('schedules.note_course', ['code' => $code, 'name' => $known->name]);
        }

        return $known ?? $this->names->addCourse($code, $first);
    }

    private function kind(Cells $cells): ?ClassKind
    {
        $text = $cells->text('jenis');
        $kind = ClassKind::fromWord(Str::lower($text));

        if ($kind === null) {
            $cells->refuse('jenis', $text === ''
                ? __('import.cell_required')
                : __('import.cell_choice', ['values' => implode(', ', ClassKind::words())]));
        }

        return $kind;
    }

    /** @return list<StudentGroup> */
    private function groups(Cells $cells): array
    {
        $semester = $cells->number('semester', 1, 14);
        $names = $this->parts('kelompok', $cells);

        if ($names !== [] && $cells->isEmpty('semester')) {
            $cells->refuse('semester', __('schedules.cell_semester'));
        }

        return $semester === null ? [] : array_map(fn (string $name): StudentGroup => $this->names->group($semester, $name), $names);
    }

    private function weeks(Cells $cells): int
    {
        if ($cells->isEmpty('minggu')) {
            return Weeks::ALL;
        }

        $weeks = WeekText::read($cells->text('minggu'));
        if ($weeks === null) {
            $cells->refuse('minggu', __('schedules.cell_weeks'));
        }

        return $weeks ?? Weeks::ALL;
    }

    /**
     * Such as "Ani Contoh, M.T. (1-7); Budi Contoh (9-15)". Names have commas,
     * so only ";" and new lines are between them.
     *
     * @return list<array{Lecturer, int|null}>
     */
    private function lecturers(Cells $cells, int $weeks): array
    {
        $lecturers = [];

        // A ";" between brackets belongs to the weeks.
        foreach (preg_split('/[;\n](?![^()]*\))/', $cells->raw('dosen')) ?: [] as $part) {
            [$name, $when] = $this->nameAndWeeks(Text::clean($part), $cells);

            if ($name === '') {
                continue;
            }

            if (mb_strlen($name) > 120) {
                $cells->refuse('dosen', __('import.cell_length', ['max' => 120]));
            }

            if ($when !== null && ($when & $weeks) === 0) {
                $cells->refuse('dosen', __('schedules.cell_lecturer_never', ['name' => $name]));
            }

            $found = $this->names->lecturers($name);
            if (count($found) > 1) {
                $cells->refuse('dosen', __('schedules.cell_lecturer_twice', ['name' => $name, 'count' => count($found)]));
            }

            $number = spl_object_id($found[0]);
            $before = $lecturers[$number] ?? [$found[0], 0];
            $lecturers[$number] = [$found[0], $when === null || $before[1] === null ? null : $when | $before[1]];
        }

        return array_values($lecturers);
    }

    /** @return array{string, int|null} */
    private function nameAndWeeks(string $text, Cells $cells): array
    {
        if (preg_match('/^(.*\S)\s*\(([^()]*)\)$/u', $text, $match) !== 1) {
            return [$text, null];
        }

        $weeks = WeekText::read($match[2]);

        if ($weeks === null) {
            // Something like "(koordinator)" isn't about weeks.
            if (preg_match('/^[\d\s,;–-]+$/u', $match[2]) !== 1) {
                return [$text, null];
            }

            $cells->refuse('dosen', __('schedules.cell_lecturer_weeks', ['name' => $match[1]]));
        }

        return [$match[1], $weeks];
    }

    /**
     * The day, the start and the length. The first two stay empty until
     * someone plans the class.
     *
     * @return array{int|null, int|null, int|null}
     */
    private function time(int $line, Cells $cells, ?ClassKind $kind, ?int $units): array
    {
        $day = $this->day($cells);
        $start = $cells->time('jam_mulai');
        $end = $cells->time('jam_selesai');
        $usual = $kind === null || $units === null ? null : $this->rules->minutes($kind, $units);

        if ($cells->isEmpty('hari') && ! ($cells->isEmpty('jam_mulai') && $cells->isEmpty('jam_selesai'))) {
            $cells->refuse('hari', __('schedules.cell_day'));
        }
        if ($cells->isEmpty('jam_mulai') && ! ($cells->isEmpty('hari') && $cells->isEmpty('jam_selesai'))) {
            $cells->refuse('jam_mulai', __('schedules.cell_start'));
        }
        if ($cells->isEmpty('sks') && ($cells->isEmpty('jam_mulai') || $cells->isEmpty('jam_selesai'))) {
            $cells->refuse('sks', __('schedules.cell_units'));
        }
        if ($start !== null && $end !== null && $end <= $start) {
            $cells->refuse('jam_selesai', __('schedules.cell_end'));
        }

        $minutes = $start !== null && $end !== null ? $end - $start : $usual;

        if ($start !== null && $minutes !== null && $start + $minutes > 1440) {
            $cells->refuse('jam_mulai', __('schedules.cell_midnight'));
        }
        if ($kind !== null && $usual !== null && $minutes !== $usual) {
            $this->notes[$line][] = __('schedules.note_length', [
                'units' => $units, 'kind' => Str::lower(__("schedules.kind_{$kind->value}")), 'usual' => $usual, 'minutes' => $minutes,
            ]);
        }

        return [$day, $start, $minutes];
    }

    private function day(Cells $cells): ?int
    {
        $text = $cells->text('hari');
        // "Jum'at" is how many people write it.
        $day = array_search(str_replace(["'", '’', '`', ' '], '', Str::lower($text)), array_map(Str::lower(...), self::DAYS), true);

        if ($text !== '' && $day === false) {
            $cells->refuse('hari', __('import.cell_choice', ['values' => implode(', ', self::DAYS)]));
        }

        return $day === false ? null : (int) $day + 1;
    }

    /**
     * The code of a room, "daring", or a place such as "lapangan: Dramaga
     * FAPERTA".
     *
     * @return array{Delivery, int|null, int|null} With the room or the zone
     */
    private function place(Cells $cells): array
    {
        $text = $cells->text('ruang');
        $room = $this->rooms->find($text);

        if ($text === '' || $room !== null) {
            return [Delivery::OnSite, $room, null];
        }

        if (in_array(Str::lower($text), ['daring', 'online'], true)) {
            return [Delivery::Online, null, null];
        }

        if (preg_match('/^lapangan\b[\s:]*(.*)$/iu', $text, $match) === 1) {
            $zone = $this->zones[Str::lower($match[1])] ?? null;

            if ($zone === null) {
                $cells->refuse('ruang', __('schedules.cell_zone', ['name' => $match[1], 'example' => Arr::first($this->zones)?->label()]));
            }

            return [Delivery::Field, null, $zone?->id];
        }

        $similar = new SimilarNames($this->rooms->all())->find($text);
        $cells->refuse('ruang', $similar === null
            ? __('schedules.cell_room', ['code' => $text])
            : __('schedules.cell_room_similar', ['code' => $text, 'similar' => $similar]));

        return [Delivery::OnSite, null, null];
    }

    /** @return list<string> */
    private function roomTypes(Cells $cells): array
    {
        $types = array_map(
            fn (string $word): ?RoomType => RoomType::fromWord(Str::lower($word)),
            Text::split($cells->raw('jenis_ruang')),
        );

        if (in_array(null, $types, true)) {
            $cells->refuse('jenis_ruang', __('schedules.cell_choices', ['values' => implode(', ', RoomType::words())]));
        }

        return array_map(fn (RoomType $type): string => $type->value, array_values(array_filter($types)));
    }

    /** @return list<string> */
    private function facilities(Cells $cells): array
    {
        return $this->facilities->spelled($this->parts('fasilitas', $cells));
    }

    /**
     * A cell with a list of names.
     *
     * @return list<string>
     */
    private function parts(string $column, Cells $cells): array
    {
        $parts = Text::split($cells->raw($column));

        if (array_any($parts, fn (string $part): bool => mb_strlen($part) > 60)) {
            $cells->refuse($column, __('import.cell_length', ['max' => 60]));
        }

        return $parts;
    }

    private function remember(int $line, ClassData $class): void
    {
        $place = $class->roomId ?? $class->zoneId;

        if ($class->day !== null && $place !== null) {
            $this->together[implode(' ', [
                $class->delivery->value, $place, $class->day, $class->start, $class->minutes, $class->weeks, $class->kind->value,
                Str::upper($class->course->code),
            ])][] = $line;
        }
    }

    /**
     * Two lines for one joint class would overlap in the room and for the
     * lecturer. Only people know if that is what they are.
     */
    private function noteJointClasses(): void
    {
        foreach ($this->together as $lines) {
            if (count($lines) > 1) {
                $this->notes[$lines[0]][] = __('schedules.note_joint', ['lines' => Arr::join($lines, ', ', ' '.__('common.and').' ')]);
            }
        }

        ksort($this->notes);
    }
}
