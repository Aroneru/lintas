<?php

namespace App\Scheduling\Enums;

/**
 * Where a class is.
 */
enum Delivery: string
{
    /** In a room. */
    case OnSite = 'on_site';

    /** Somewhere in a zone, such as a farm or a pond. */
    case Field = 'field';

    case Online = 'online';
}
