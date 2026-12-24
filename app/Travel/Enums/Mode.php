<?php

namespace App\Travel\Enums;

use App\Travel\Routing\Network;

/**
 * How people get from one class to the next.
 */
enum Mode: string
{
    case Walk = 'walk';
    case Ojol = 'ojol';
    case Car = 'car';
    case Angkot = 'angkot';
    case Bus = 'bus';

    /**
     * Everyone can walk or order an ojol. Not everyone has a car, and nobody
     * can count on a bus or an angkot that comes at the right moment.
     */
    public function setsLimit(): bool
    {
        return $this === self::Walk || $this === self::Ojol;
    }

    /**
     * Where the calculated minutes come from. The campus bus has none, because
     * its stops and hours aren't published.
     */
    public function network(): ?Network
    {
        return match ($this) {
            self::Walk => Network::Walk,
            self::Ojol, self::Car, self::Angkot => Network::Ride,
            self::Bus => null,
        };
    }

    /**
     * How much longer a ride takes than by motorcycle. For the 15 km from
     * Bogor to Dramaga, IPB advises 45, 60 and 90 minutes.
     */
    public function slowness(): float
    {
        return match ($this) {
            self::Car => 60 / 45,
            self::Angkot => 90 / 45,
            default => 1,
        };
    }
}
