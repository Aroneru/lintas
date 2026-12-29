<?php

namespace App\Academic\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Something a room can have, such as a projector.
 *
 * @property int $id
 * @property string $name
 */
class Facility extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * The numbers of these facilities by their name in lowercase, because "ac"
     * is the same as "AC". It adds the ones that nobody used before.
     *
     * @param  iterable<string>  $names
     * @return array<array-key, int>
     */
    public static function numbers(iterable $names): array
    {
        $numbers = [];
        foreach (self::all() as $facility) {
            $numbers[Str::lower($facility->name)] = $facility->id;
        }

        foreach ($names as $name) {
            $numbers[Str::lower($name)] ??= self::create(['name' => $name])->id;
        }

        return $numbers;
    }
}
