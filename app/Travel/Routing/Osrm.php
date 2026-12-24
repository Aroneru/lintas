<?php

namespace App\Travel\Routing;

use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Support\Facades\Http;

/**
 * Asks OSRM for distances and routes. Only while they are calculated: pages
 * always use what is stored.
 */
final readonly class Osrm
{
    /**
     * @param  array{walk: int, ride: int}  $ports
     */
    public function __construct(private array $ports) {}

    /**
     * @param  list<Point>  $from
     * @param  list<Point>  $to
     */
    public function table(Network $network, array $from, array $to): Table
    {
        return new Table($this->ask($network, 'table', [...$from, ...$to], [
            'annotations' => 'duration,distance',
            'sources' => implode(';', array_keys($from)),
            'destinations' => implode(';', array_map(fn (int $index): int => count($from) + $index, array_keys($to))),
        ]));
    }

    /**
     * The way from one place to another, as an encoded polyline with five
     * decimals (1 m).
     */
    public function line(Network $network, Point $from, Point $to): string
    {
        return $this->ask($network, 'route', [$from, $to], [
            'overview' => 'full',
            'geometries' => 'polyline',
        ])['routes'][0]['geometry'];
    }

    /**
     * @param  list<Point>  $places
     * @param  array<string, string>  $options
     */
    private function ask(Network $network, string $service, array $places, array $options): mixed
    {
        $coordinates = implode(';', array_map(
            fn (Point $place): string => sprintf('%.6F,%.6F', $place->getLongitude(), $place->getLatitude()),
            $places,
        ));

        return Http::timeout(60)
            ->get("http://127.0.0.1:{$this->ports[$network->value]}/{$service}/v1/{$network->value}/{$coordinates}", $options)
            ->throw()
            ->json();
    }
}
