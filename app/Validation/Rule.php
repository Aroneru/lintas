<?php

namespace App\Validation;

/**
 * What a schedule can break, in the order in which it is reported.
 */
enum Rule: string
{
    case RoomOverlap = 'ROOM_OVERLAP';
    case LecturerOverlap = 'LECTURER_OVERLAP';
    case GroupOverlap = 'GROUP_OVERLAP';
    case RoomTooSmall = 'ROOM_TOO_SMALL';
    case RoomWrongType = 'ROOM_WRONG_TYPE';
    case RoomLacksFacility = 'ROOM_LACKS_FACILITY';
    case RoomBlocked = 'ROOM_BLOCKED';
    case LecturerUnavailable = 'LECTURER_UNAVAILABLE';
    case OutsideHours = 'OUTSIDE_HOURS';
    case BreakTime = 'BREAK_TIME';
    case TravelTooShort = 'TRAVEL_TOO_SHORT';
    case RegionSameDay = 'REGION_SAME_DAY';
    case LongWalk = 'LONG_WALK';

    /** Missing data. It never counts as enough time, and never as too little. */
    case TravelUnknown = 'TRAVEL_UNKNOWN';

    /** Whether it is about people who go from one class to the next. */
    public function isMove(): bool
    {
        return match ($this) {
            self::TravelTooShort, self::RegionSameDay, self::LongWalk, self::TravelUnknown => true,
            default => false,
        };
    }
}
