<?php

namespace App\Academic\Actions;

use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Academic\Models\RoomAlias;
use App\Academic\RoomData;
use App\ChangeLog\ChangeLog;
use App\Support\Version;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only way to create or change a room. The form, the import and the seed
 * data all use it, so they follow the same rules.
 */
class SaveRoom
{
    /** Any fixed number works, as long as nothing else uses it. */
    private const LOCK = 7_200_501;

    /**
     * @param  CarbonInterface|null  $version  The "updated_at" that the person saw, to not overwrite a newer change
     * @param  bool  $synthetic  Invented rooms, only for the seed data
     * @param  array<string, mixed>  $logDetails  For example that it came from an import
     *
     * @throws ValidationException
     */
    public function handle(RoomData $data, ?Room $room = null, ?CarbonInterface $version = null, bool $synthetic = false, array $logDetails = []): Room
    {
        $room ??= new Room(['synthetic' => $synthetic]);

        ChangeLog::record($room, function () use ($data, $room, $version): void {
            // One save at a time. A code may be in use as another room's former
            // code, and a unique index can't look at two tables.
            DB::select('select pg_advisory_xact_lock(?)', [self::LOCK]);

            if ($version !== null) {
                Version::check($room, $version);
            }

            $this->checkCodes($data, $room);

            $room->fill([
                'code' => $data->code,
                'building_id' => $data->buildingId,
                'floor' => $data->floor,
                'capacity' => $data->capacity,
                'type' => $data->type,
                'step_free' => $data->stepFree,
                'status' => $data->status,
                'managed_by' => $data->managedBy,
                'note' => $data->note,
            ]);
            $room->save();

            $facilitiesChanged = $this->saveFacilities($room, $data->facilities);
            $aliasesChanged = $this->saveAliases($room, $data->aliases);

            // "updated_at" is the version that the form compares.
            if ($facilitiesChanged || $aliasesChanged) {
                $room->touch();
            }
        }, $logDetails);

        return $room;
    }

    /**
     * @throws ValidationException
     */
    private function checkCodes(RoomData $data, Room $room): void
    {
        $startsLikeSynthetic = Str::startsWith(Str::upper($data->code), Room::SYNTHETIC_PREFIX);

        if ($startsLikeSynthetic && ! $room->synthetic) {
            throw ValidationException::withMessages(['code' => __('rooms.synthetic_prefix', ['prefix' => Room::SYNTHETIC_PREFIX])]);
        }

        $fields = [Str::upper($data->code) => 'code'];
        foreach ($data->aliases as $alias) {
            $fields[Str::upper($alias)] ??= 'aliases';
        }

        $taken = DB::table('rooms')
            ->whereIn(DB::raw('upper(code)'), array_keys($fields))
            ->where('id', '<>', $room->id ?? 0)
            ->select(DB::raw('upper(code) as wanted'), 'code as room')
            ->unionAll(DB::table('room_aliases')
                ->join('rooms', 'rooms.id', '=', 'room_aliases.room_id')
                ->whereIn(DB::raw('upper(room_aliases.code)'), array_keys($fields))
                ->where('rooms.id', '<>', $room->id ?? 0)
                ->select(DB::raw('upper(room_aliases.code) as wanted'), 'rooms.code as room'))
            ->get();

        $messages = [];
        foreach ($taken as $row) {
            $messages[$fields[$row->wanted]][] = __('rooms.code_taken', ['code' => $row->wanted, 'room' => $row->room]);
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * @param  list<string>  $names
     * @return bool Whether something changed
     */
    private function saveFacilities(Room $room, array $names): bool
    {
        $ids = [];
        foreach ($names as $name) {
            $ids[] = Facility::query()->whereRaw('lower(name) = lower(?)', [$name])->value('id')
                ?? Facility::create(['name' => $name])->id;
        }

        return array_filter($room->facilities()->sync(array_unique($ids))) !== [];
    }

    /**
     * @param  list<string>  $codes
     * @return bool Whether something changed
     */
    private function saveAliases(Room $room, array $codes): bool
    {
        $wanted = collect($codes)
            ->unique(fn (string $code): string => Str::upper($code))
            ->reject(fn (string $code): bool => Str::upper($code) === Str::upper($room->code))
            ->values();
        $current = RoomAlias::where('room_id', $room->id)->pluck('code');

        if ($current->sort()->values()->all() === $wanted->sort()->values()->all()) {
            return false;
        }

        RoomAlias::where('room_id', $room->id)->delete();
        $room->aliases()->createMany($wanted->map(fn (string $code): array => ['code' => $code]));

        return true;
    }
}
