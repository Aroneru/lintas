<?php

namespace App\Academic\Import;

/**
 * What saving a file does with one of its rows.
 */
enum RoomFileAction
{
    case Create;
    case Update;
    /** The room already has these values. */
    case Nothing;
    /** Something in the row is wrong. */
    case Refuse;
}
