<?php

namespace App\Travel\Enums;

/**
 * How Lintas knows a travel time.
 */
enum Origin: string
{
    /** From a route on the map and the settings. */
    case Computed = 'computed';

    /** Someone went there and looked at the clock. */
    case Measured = 'measured';

    /** Someone who knows better set it, with a reason. */
    case Manual = 'manual';
}
