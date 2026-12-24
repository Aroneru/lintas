<?php

namespace App\Travel\Routing;

use Clickbar\Magellan\Data\Geometries\Point;

/**
 * All walks and rides between the places of a list. A place is its number in
 * that list.
 */
final class Ways
{
    /** @var array{walk: Table, ride: Table} */
    private readonly array $tables;

    /** @var array<string, string> */
    private array $lines = [];

    /**
     * @param  list<Point>  $places
     */
    public function __construct(private readonly Osrm $osrm, private readonly array $places)
    {
        $this->tables = [
            'walk' => $osrm->table(Network::Walk, $places, $places),
            'ride' => $osrm->table(Network::Ride, $places, $places),
        ];
    }

    public function table(Network $network): Table
    {
        return $this->tables[$network->value];
    }

    /**
     * Many ways share a ride, so each line is only asked for once.
     */
    public function line(Network $network, int $from, int $to): string
    {
        return $this->lines["{$network->value} {$from} {$to}"]
            ??= $this->osrm->line($network, $this->places[$from], $this->places[$to]);
    }
}
