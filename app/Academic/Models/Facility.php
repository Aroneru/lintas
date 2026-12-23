<?php

namespace App\Academic\Models;

use Illuminate\Database\Eloquent\Model;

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
}
