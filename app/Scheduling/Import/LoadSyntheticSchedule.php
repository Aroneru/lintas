<?php

namespace App\Scheduling\Import;

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\LecturerTime;
use App\Academic\Models\Room;
use App\Academic\Models\RoomBlock;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Support\Csv;
use App\Support\Table\TableReader;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Activitylog\Facades\Activity;

/**
 * An invented schedule with problems of every kind, until IPB shares a real
 * one. It comes in like any other file, so it also shows what an import does.
 */
class LoadSyntheticSchedule
{
    private const string NAME = 'Jadwal contoh (data sintetis)';

    public function __construct(
        private TableReader $reader,
        private ScheduleFileCheck $check,
        private ImportSchedule $importSchedule,
    ) {}

    /**
     * @return int|null How many classes were added. Null if the schedule was there already
     */
    public function handle(string $folder): ?int
    {
        if (Schedule::where('synthetic', true)->exists()) {
            return null;
        }

        return $this->quietly(function () use ($folder): int {
            $term = Term::where('name', Csv::read("{$folder}/terms.csv")[0]['name'])->firstOrFail();
            $file = $this->reader->read(ScheduleFile::template(), "{$folder}/schedule_synthetic.csv", 'schedule_synthetic.csv');
            $report = $this->check->handle($file, $term);

            foreach ($report->refused() as $row) {
                throw new RuntimeException("Line {$row->number} of the invented schedule can't be used: ".implode(' ', $row->errors));
            }

            $this->importSchedule->handle($file, $term, self::NAME, $report->fingerprint())->update(['synthetic' => true]);
            $this->addTimes($folder, $term);

            return count($report->rows);
        });
    }

    /**
     * For when a real schedule is in. Its courses, groups and lecturers go
     * too, unless another schedule needs them.
     *
     * @return bool Whether there was one
     */
    public function remove(): bool
    {
        return $this->quietly(function (): bool {
            $classes = ClassSession::whereIn('schedule_id', Schedule::where('synthetic', true)->select('id'));
            $groups = DB::table('class_session_group')->whereIn('class_session_id', $classes->select('id'))->distinct()->pluck('student_group_id');
            $removed = Schedule::where('synthetic', true)->delete();

            Course::where('code', 'like', 'SIN-%')
                ->whereNotIn('id', ClassSession::select('course_id'))
                ->delete();
            Lecturer::where('name', 'like', 'Dosen Fiktif %')
                ->whereNotIn('id', DB::table('class_session_lecturer')->select('lecturer_id'))
                ->delete();

            // The practical groups first. A class of students stays if one of them does.
            $unused = StudentGroup::whereKey($groups)->whereNotIn('id', DB::table('class_session_group')->select('student_group_id'));
            (clone $unused)->whereNotNull('parent_id')->delete();
            (clone $unused)->whereNotIn('id', StudentGroup::whereNotNull('parent_id')->select('parent_id'))->delete();

            return $removed > 0;
        });
    }

    /** When lecturers can't come and rooms are closed. The file of a schedule has no place for that. */
    private function addTimes(string $folder, Term $term): void
    {
        $lecturers = Lecturer::pluck('id', 'name');
        foreach (Csv::read("{$folder}/schedule_lecturer_times.csv") as $row) {
            LecturerTime::firstOrCreate([
                'lecturer_id' => $lecturers[$row['lecturer']],
                'term_id' => $term->id,
                'day' => (int) $row['day'],
                'from' => $row['from'],
                'until' => $row['until'],
            ]);
        }

        $rooms = Room::where('synthetic', true)->pluck('id', 'code');
        foreach (Csv::read("{$folder}/schedule_room_blocks.csv") as $row) {
            RoomBlock::firstOrCreate([
                'room_id' => $rooms[$row['room']],
                'starts_at' => Carbon::parse($row['from']),
                'ends_at' => Carbon::parse($row['until'])->addDay(),
                'reason' => $row['reason'],
            ]);
        }
    }

    /**
     * Seed data isn't something a person changed, so it stays out of the log.
     *
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function quietly(callable $change): mixed
    {
        return Activity::withoutLogging(fn (): mixed => DB::transaction($change(...)));
    }
}
