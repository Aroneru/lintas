<?php

namespace App\Travel\Enums;

/**
 * What people do during a part of a trip.
 */
enum PartKind: string
{
    case Walk = 'walk';

    /** Wait for a driver, or park. */
    case Pickup = 'pickup';

    case Ride = 'ride';

    /** From door to door, because someone entered the whole trip. */
    case Trip = 'trip';

    /** More of the same, because someone entered it for outside peak hours. */
    case Peak = 'peak';

    /** To another room in the same zone. */
    case Within = 'within';
}
