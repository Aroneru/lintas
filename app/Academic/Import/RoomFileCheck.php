<?php

namespace App\Academic\Import;

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Academic\RoomCodes;
use App\Academic\RoomData;
use App\Gis\Models\Building;
use App\Support\Text;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Says what each row of a file would do: add a room, change one, nothing, or
 * what is wrong with it. This saves nothing.
 */
final class RoomFileCheck
{
    private BuildingFinder $buildings;

    private RoomCodes $codes;

    /** @var array<array-key, Room> By their code in capitals */
    private array $rooms;

    /** @var array<array-key, string> How a facility is spelled, by its name in lowercase */
    private array $facilities;

    /** @var list<string> */
    private array $newFacilities;

    /** @var array<array-key, int> The row that uses a code, by that code in capitals */
    private array $usedIn;

    public function handle(RoomFile $file): RoomFileReport
    {
        $this->buildings = new BuildingFinder;
        $this->codes = RoomCodes::inUse();
        $this->rooms = Room::with(['building:id,zone_id,name,code', 'building.zone:id,code', 'facilities', 'aliases'])
            ->get()->keyBy(fn (Room $room): string => Str::upper($room->code))->all();
        $this->facilities = Facility::pluck('name')->keyBy(fn (string $name): string => Str::lower($name))->all();
        $this->newFacilities = [];
        $this->usedIn = [];

        $rows = [];
        foreach ($file->rows as $number => $cells) {
            $rows[] = $this->row($number, $cells);
        }

        return new RoomFileReport($rows, $this->newFacilities);
    }

    /**
     * @param  array<string, string|null>  $cells
     */
    private function row(int $number, array $cells): RoomFileRow
    {
        $text = array_map(Text::clean(...), $cells);
        $code = $text['kode_ruang'];
        $type = Str::lower($text['jenis_ruang']);
        $stepFree = Str::lower($text['akses_kursi_roda']);
        $status = Str::lower($text['status']);
        $note = mb_scrub((string) $cells['catatan']);
        $facilities = $this->spelled(Text::split($cells['fasilitas']));
        $aliases = Text::split($cells['kode_lain']);

        $room = $this->rooms[Str::upper($code)] ?? null;
        $campus = $this->buildings->campus($text['kampus']);
        $building = $campus === null ? null : $this->buildings->find($campus, $text['gedung']);

        // One message per cell is enough. The first one counts.
        $errors = array_fill_keys(array_keys($cells, null, true), __('import.cell_not_text'))
            + $this->mistakes([
                ...$text,
                'jenis_ruang' => $type,
                'akses_kursi_roda' => $stepFree,
                'status' => $status,
                'catatan' => $note,
                'fasilitas' => $facilities,
                'kode_lain' => $aliases,
            ])
            + array_filter([
                'kode_ruang' => $this->codeProblem([$code], $number, $room),
                'kampus' => $campus === null
                    ? __('import.campus_unknown', ['campuses' => implode(', ', $this->buildings->campusNames())])
                    : null,
                'gedung' => is_string($building) ? $building : null,
                'kode_lain' => $this->codeProblem($aliases, $number, $room),
            ]);

        if ($errors !== [] || ! $building instanceof Building) {
            // In the order of the columns.
            return new RoomFileRow($number, $code, array_replace(array_intersect_key($text, $errors), $errors));
        }

        $data = new RoomData(
            code: $code,
            buildingId: $building->id,
            floor: (int) $text['lantai'],
            capacity: (int) $text['kapasitas'],
            type: RoomType::fromWord($type) ?? RoomType::Other,
            stepFree: StepFree::fromWord($stepFree) ?? StepFree::Unknown,
            status: RoomStatus::fromWord($status) ?? RoomStatus::Active,
            facilities: $facilities,
            aliases: $aliases,
            managedBy: $text['pengelola'] === '' ? null : $text['pengelola'],
            note: $note === '' ? null : $note,
        );

        return new RoomFileRow(
            $number,
            $code,
            data: $data,
            building: $building,
            room: $room,
            changes: $room === null ? [] : $this->changes($data, $building, $room),
        );
    }

    /**
     * What can be seen from the row alone.
     *
     * @param  array<string, string|list<string>>  $values
     * @return array<string, string> By column
     */
    private function mistakes(array $values): array
    {
        $rules = RoomData::rules();

        $messages = Validator::make($values, [
            'kode_ruang' => $rules['code'],
            'kampus' => ['required'],
            'gedung' => ['required'],
            'lantai' => $rules['floor'],
            'kapasitas' => $rules['capacity'],
            'jenis_ruang' => ['required', Rule::in(RoomType::words())],
            'fasilitas' => $rules['facilities'],
            'fasilitas.*' => $rules['facilities.*'],
            'akses_kursi_roda' => [Rule::in(StepFree::words())],
            'kode_lain' => $rules['aliases'],
            'kode_lain.*' => $rules['aliases.*'],
            'pengelola' => $rules['managed_by'],
            'status' => [Rule::in(RoomStatus::words())],
            'catatan' => $rules['note'],
        ], [
            'required' => __('import.cell_required'),
            'integer' => __('import.cell_integer'),
            'between' => ['numeric' => __('import.cell_between')],
            'max' => ['string' => __('import.cell_length'), 'array' => __('import.cell_items')],
            'in' => __('import.cell_choice'),
        ])->errors()->messages();

        $mistakes = [];
        foreach ($messages as $key => $texts) {
            $mistakes[Str::before($key, '.')] ??= $texts[0];
        }

        return $mistakes;
    }

    /**
     * @param  list<string>  $codes
     * @return string|null The first problem. The other codes still count for the rows below
     */
    private function codeProblem(array $codes, int $number, ?Room $room): ?string
    {
        $first = null;

        foreach (array_filter($codes, fn (string $code): bool => $code !== '') as $code) {
            $problem = $this->codes->problem($code, $room) ?? $this->repeated($code, $number);
            $first ??= $problem;
        }

        return $first;
    }

    /** Whether a row above has this code as well. */
    private function repeated(string $code, int $number): ?string
    {
        $row = $this->usedIn[Str::upper($code)] ??= $number;

        if ($row === $number) {
            return null;
        }

        return __('import.code_repeated', ['code' => $code, 'line' => $row]);
    }

    /**
     * Writes facilities like the ones that are known, so "ac" is AC.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function spelled(array $names): array
    {
        return array_map(function (string $name): string {
            $key = Str::lower($name);

            if (! isset($this->facilities[$key])) {
                $this->facilities[$key] = $name;
                $this->newFacilities[] = $name;
            }

            return $this->facilities[$key];
        }, $names);
    }

    /**
     * @return list<array{field: string, old: mixed, new: mixed}>
     */
    private function changes(RoomData $data, Building $building, Room $room): array
    {
        $old = RoomData::of($room)->values();
        $changes = [];

        foreach ($data->values() as $field => $new) {
            if ($new !== $old[$field]) {
                $changes[] = $field === 'building_id'
                    ? ['field' => 'building', 'old' => $room->building->label(), 'new' => $building->label()]
                    : ['field' => $field, 'old' => $old[$field], 'new' => $new];
            }
        }

        return $changes;
    }
}
