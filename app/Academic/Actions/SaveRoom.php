<?php

namespace App\Academic\Actions;

use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Academic\RoomCodes;
use App\Academic\RoomData;
use App\ChangeLog\ChangeLog;
use App\Support\Version;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only way to create or change rooms. The form, the import and the seed
 * data all use it, so they follow the same rules.
 *
 * A "change" is what a room becomes, together with that room.
 *
 * @phpstan-type Change array{RoomData, Room}
 */
class SaveRoom
{
    /**
     * @param  Room|null  $room  Null for a new one
     * @param  CarbonInterface|null  $version  The "updated_at" that the person saw, to not overwrite a newer change
     *
     * @throws ValidationException
     */
    public function handle(RoomData $data, ?Room $room = null, ?CarbonInterface $version = null): Room
    {
        $room ??= new Room;

        DB::transaction(function () use ($data, $room, $version): void {
            RoomCodes::lock();

            if ($version !== null) {
                Version::check($room, $version);
            }

            $this->save([[$data, $room]]);
        });

        return $room;
    }

    /**
     * Many rooms at once, with about as many queries as for one.
     *
     * @param  list<Change>  $changes  Two of these rooms can't have the same code
     * @param  array<string, mixed>  $logDetails  For example that they come from a file
     *
     * @throws ValidationException
     */
    public function all(array $changes, array $logDetails = []): void
    {
        DB::transaction(function () use ($changes, $logDetails): void {
            RoomCodes::lock();
            $this->save($changes, $logDetails);
        });
    }

    /**
     * @param  list<Change>  $changes
     * @param  array<string, mixed>  $logDetails
     */
    private function save(array $changes, array $logDetails = []): void
    {
        $this->checkCodes($changes);

        $changes = $this->withoutEqual($changes);

        ChangeLog::recordAll(array_column($changes, 1), function () use ($changes): void {
            $this->saveRooms($changes);
            $this->saveFacilities($changes);
            $this->saveAliases($changes);
        }, $logDetails);
    }

    /**
     * @param  list<Change>  $changes
     *
     * @throws ValidationException
     */
    private function checkCodes(array $changes): void
    {
        $codes = RoomCodes::inUse();
        $problems = [];

        foreach ($changes as [$data, $room]) {
            $problems['code'][] = $codes->problem($data->code, $room);

            foreach ($data->aliases as $alias) {
                $problems['aliases'][] = $codes->problem($alias, $room);
            }
        }

        $problems = array_filter(array_map(array_filter(...), $problems));

        if ($problems !== []) {
            throw ValidationException::withMessages($problems);
        }
    }

    /**
     * Rooms that already have their new values are left alone, so their version
     * stays the same.
     *
     * @param  list<Change>  $changes
     * @return list<Change>
     */
    private function withoutEqual(array $changes): array
    {
        $existing = array_filter(array_column($changes, 1), fn (Room $room): bool => $room->exists);
        (new Collection($existing))->load(['facilities', 'aliases']);

        return array_values(array_filter($changes, function (array $change): bool {
            [$data, $room] = $change;

            return ! $room->exists || $data->values() !== RoomData::of($room)->values();
        }));
    }

    /**
     * @param  list<Change>  $changes
     */
    private function saveRooms(array $changes): void
    {
        $this->giveNumbers(array_values(array_filter(
            array_column($changes, 1),
            fn (Room $room): bool => ! $room->exists,
        )));

        foreach ($changes as [$data, $room]) {
            $room->fill(Arr::except($data->values(), ['facilities', 'aliases']));
            // The form compares this as the version, also when only the
            // facilities or other codes change.
            $room->setUpdatedAt($room->freshTimestamp());
            if (! $room->exists) {
                $room->setCreatedAt($room->updated_at);
            }
        }

        foreach (array_chunk(array_column($changes, 1), 1000) as $rooms) {
            DB::table('rooms')->upsert(array_map(fn (Room $room): array => $room->getAttributes(), $rooms), 'id');
        }

        foreach ($changes as [, $room]) {
            $room->exists = true;
            $room->syncOriginal();
        }
    }

    /**
     * With its number, a new room can be saved in one query with all others.
     *
     * @param  list<Room>  $rooms
     */
    private function giveNumbers(array $rooms): void
    {
        $numbers = DB::select(
            "select nextval(pg_get_serial_sequence('rooms', 'id')) as id from generate_series(1, ?)",
            [count($rooms)],
        );

        foreach ($rooms as $index => $room) {
            $room->id = $numbers[$index]->id;
        }
    }

    /**
     * @param  list<Change>  $changes
     */
    private function saveFacilities(array $changes): void
    {
        $ids = Facility::all()
            ->mapWithKeys(fn (Facility $facility): array => [Str::lower($facility->name) => $facility->id])
            ->all();
        $rows = [];

        foreach ($changes as [$data, $room]) {
            foreach ($data->facilities as $name) {
                $ids[Str::lower($name)] ??= Facility::create(['name' => $name])->id;
                $rows[] = ['room_id' => $room->id, 'facility_id' => $ids[Str::lower($name)]];
            }
        }

        $this->replace('facility_room', $changes, $rows);
    }

    /**
     * @param  list<Change>  $changes
     */
    private function saveAliases(array $changes): void
    {
        $rows = [];

        foreach ($changes as [$data, $room]) {
            foreach ($data->aliases as $code) {
                $rows[] = ['room_id' => $room->id, 'code' => $code];
            }
        }

        $this->replace('room_aliases', $changes, $rows);
    }

    /**
     * Puts these rows in the place of everything the rooms have in a table.
     *
     * @param  list<Change>  $changes
     * @param  list<array<string, int|string>>  $rows
     */
    private function replace(string $table, array $changes, array $rows): void
    {
        DB::table($table)
            ->whereIn('room_id', array_map(fn (Room $room): int => $room->id, array_column($changes, 1)))
            ->delete();

        foreach (array_chunk($rows, 5000) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}
