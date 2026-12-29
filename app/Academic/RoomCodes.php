<?php

namespace App\Academic;

use App\Academic\Models\Room;
use App\Support\SimilarNames;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The codes and other codes that rooms have now. Capitals don't matter: "cb 3"
 * and "CB 3" are the same room.
 */
final class RoomCodes
{
    /** Any fixed number works, as long as nothing else uses it. */
    private const LOCK = 7_200_501;

    /**
     * @param  array<array-key, array{id: int, code: string}>  $owners  The room that has a code, by that code in capitals
     */
    private function __construct(private array $owners) {}

    /**
     * Lets one transaction at a time change rooms. A code may be in use as
     * another room's other code, and a unique index can't look at two tables.
     */
    public static function lock(): void
    {
        DB::select('select pg_advisory_xact_lock(?)', [self::LOCK]);
    }

    public static function inUse(): self
    {
        $rows = DB::table('rooms')
            ->select('id', 'code', 'code as used')
            ->unionAll(DB::table('room_aliases')
                ->join('rooms', 'rooms.id', '=', 'room_aliases.room_id')
                ->select('rooms.id', 'rooms.code', 'room_aliases.code as used'))
            ->get();

        $owners = [];
        foreach ($rows as $row) {
            $owners[Str::upper($row->used)] = ['id' => $row->id, 'code' => $row->code];
        }

        return new self($owners);
    }

    /** The number of the room that has this code, also as another code. */
    public function find(string $code): ?int
    {
        return $this->owners[Str::upper($code)]['id'] ?? null;
    }

    /** The code that people probably mean with one that no room has. */
    public function similar(string $code): ?string
    {
        return new SimilarNames(array_column($this->owners, 'code'))->find($code);
    }

    /** Why a room can't have this code, or null if it can. */
    public function problem(string $code, ?Room $room): ?string
    {
        if (Str::startsWith(Str::upper($code), Room::SYNTHETIC_PREFIX) && $room?->synthetic !== true) {
            return __('rooms.synthetic_prefix', ['prefix' => Room::SYNTHETIC_PREFIX]);
        }

        $owner = $this->owners[Str::upper($code)] ?? null;

        if ($owner === null || $owner['id'] === $room?->id) {
            return null;
        }

        return __('rooms.code_taken', ['code' => $code, 'room' => $owner['code']]);
    }
}
