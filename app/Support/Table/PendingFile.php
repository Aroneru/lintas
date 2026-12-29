<?php

namespace App\Support\Table;

use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * Keeps an uploaded file until its owner saves or cancels it, for a day at
 * most. Everyone has one file of each kind, and only ever sees their own.
 */
enum PendingFile: string
{
    case Rooms = 'room-files';
    case Schedules = 'schedule-files';

    /**
     * @param  array<string, int|string>  $about  See Table
     */
    public function put(User $owner, Table $table, array $about = []): void
    {
        self::disk()->put($this->path($owner), json_encode(
            [...get_object_vars($table), 'about' => $about],
            JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
        ));
    }

    public function get(User $owner): ?Table
    {
        $path = $this->path($owner);

        if (! self::disk()->exists($path)) {
            return null;
        }

        if (self::isOld($path)) {
            $this->forget($owner);

            return null;
        }

        /** @var array{name: string, rows: array<int, array<string, string|null>>, unused: list<string>, about?: array<string, int|string>} $saved */
        $saved = json_decode((string) self::disk()->get($path), true, flags: JSON_THROW_ON_ERROR);

        return new Table($saved['name'], $saved['rows'], $saved['unused'], $saved['about'] ?? []);
    }

    public function forget(User $owner): void
    {
        self::disk()->delete($this->path($owner));
    }

    /** For the scheduler: files that nobody came back for. */
    public static function forgetOld(): void
    {
        foreach (self::cases() as $kind) {
            self::disk()->delete(array_filter(self::disk()->files($kind->value), self::isOld(...)));
        }
    }

    private static function isOld(string $path): bool
    {
        return Carbon::createFromTimestamp(self::disk()->lastModified($path))->addDay()->isPast();
    }

    private function path(User $owner): string
    {
        return "{$this->value}/{$owner->id}.json";
    }

    /** Not reachable from the web. */
    private static function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
