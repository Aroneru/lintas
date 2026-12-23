<?php

namespace App\Academic\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Another code for a room, for example one from an older list.
 *
 * @property int $id
 * @property int $room_id
 * @property string $code
 */
class RoomAlias extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
