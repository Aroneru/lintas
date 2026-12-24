<?php

namespace App\Travel;

use App\Support\Csv;
use Clickbar\Magellan\Data\Geometries\Point;

/**
 * A place at the edge of a campus where a driver can stop.
 */
final readonly class PickupPoint
{
    /**
     * @param  string  $campus  The code of the campus
     */
    public function __construct(public string $campus, public string $name, public Point $location) {}

    /**
     * @return list<self>
     */
    public static function read(string $path): array
    {
        return array_map(
            fn (array $row): self => new self($row['campus'], $row['name'], Point::makeGeodetic((float) $row['lat'], (float) $row['lon'])),
            Csv::read($path),
        );
    }
}
