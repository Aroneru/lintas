<?php

namespace App\Academic\Import;

use App\Academic\Actions\SaveRoom;
use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Models\Room;
use App\Academic\RoomData;
use App\Gis\Models\Building;
use App\Support\Csv;
use App\Support\Text;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Activitylog\Facades\Activity;

/**
 * Invented rooms in real buildings, until IPB shares its own list. Each one is
 * marked as synthetic, and its code starts with "SIN-".
 */
class LoadSyntheticRooms
{
    public function __construct(private SaveRoom $saveRoom) {}

    /**
     * Adds the rooms that aren't there yet.
     *
     * @return int How many rooms were added
     */
    public function handle(string $file): int
    {
        return $this->quietly(function () use ($file): int {
            $known = Room::where('synthetic', true)->pluck('code')->all();
            $buildings = Building::whereNotNull('osm_id')->pluck('id', 'osm_id');
            $changes = [];

            foreach (Csv::read($file) as $row) {
                if (in_array($row['kode_ruang'], $known, true)) {
                    continue;
                }

                $changes[] = [new RoomData(
                    code: $row['kode_ruang'],
                    buildingId: $buildings[$row['osm_building']] ?? throw new RuntimeException("Building {$row['osm_building']} of room {$row['kode_ruang']} isn't loaded."),
                    floor: (int) $row['lantai'],
                    capacity: (int) $row['kapasitas'],
                    type: RoomType::fromWord($row['jenis_ruang']) ?? throw new RuntimeException("Unknown room type {$row['jenis_ruang']}."),
                    stepFree: StepFree::fromWord($row['akses_kursi_roda']) ?? StepFree::Unknown,
                    status: RoomStatus::fromWord($row['status']) ?? RoomStatus::Active,
                    facilities: Text::split($row['fasilitas']),
                    note: $row['catatan'],
                ), new Room(['synthetic' => true])];
            }

            $this->saveRoom->all($changes);

            return count($changes);
        });
    }

    /**
     * For when the real rooms are in.
     *
     * @param  array<int>  $inUse  Rooms that something else needs. These stay
     * @return int How many rooms were removed
     */
    public function remove(array $inUse): int
    {
        return $this->quietly(fn (): int => Room::where('synthetic', true)->whereKeyNot($inUse)->delete());
    }

    /**
     * Seed data isn't something a person changed, so it stays out of the log.
     *
     * @param  callable(): int  $change
     */
    private function quietly(callable $change): int
    {
        return Activity::withoutLogging(fn (): int => DB::transaction($change(...)));
    }
}
