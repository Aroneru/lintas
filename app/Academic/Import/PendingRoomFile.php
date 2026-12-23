<?php

namespace App\Academic\Import;

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps an uploaded file until its owner saves or cancels it, for a day at
 * most. Everyone has one file, and only ever sees their own.
 */
final class PendingRoomFile
{
    private const FOLDER = 'room-files';

    public static function put(User $owner, RoomFile $file): void
    {
        self::disk()->put(self::path($owner), json_encode($file, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    public static function get(User $owner): ?RoomFile
    {
        $path = self::path($owner);

        if (! self::disk()->exists($path)) {
            return null;
        }

        if (self::isOld($path)) {
            self::forget($owner);

            return null;
        }

        /** @var array{name: string, rows: array<int, array<string, string|null>>, unused: list<string>} $saved */
        $saved = json_decode((string) self::disk()->get($path), true, flags: JSON_THROW_ON_ERROR);

        return new RoomFile($saved['name'], $saved['rows'], $saved['unused']);
    }

    public static function forget(User $owner): void
    {
        self::disk()->delete(self::path($owner));
    }

    /** For the scheduler: files that nobody came back for. */
    public static function forgetOld(): void
    {
        self::disk()->delete(array_filter(self::disk()->files(self::FOLDER), self::isOld(...)));
    }

    private static function isOld(string $path): bool
    {
        return Carbon::createFromTimestamp(self::disk()->lastModified($path))->addDay()->isPast();
    }

    private static function path(User $owner): string
    {
        return self::FOLDER."/{$owner->id}.json";
    }

    /** Not reachable from the web. */
    private static function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
