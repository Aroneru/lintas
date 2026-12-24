<?php

namespace App\Travel\Routing;

/**
 * What OSRM calculates. The rules for each are in the folder osrm.
 */
enum Network: string
{
    case Walk = 'walk';
    case Ride = 'ride';
}
