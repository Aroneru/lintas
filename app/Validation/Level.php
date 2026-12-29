<?php

namespace App\Validation;

enum Level: string
{
    case Broken = 'broken';

    /** The trip itself fits, but not with the buffer. */
    case Tight = 'tight';

    /** Nobody knows how long the trip takes. */
    case Unknown = 'unknown';
}
