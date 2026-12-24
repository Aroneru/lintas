<?php

namespace Tests\Feature\Travel;

use Database\Factories\Square;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Stands in for OSRM. It knows a street from every place to every other, so
 * all ways are straight lines. South of Bogor there are no streets.
 */
final class InventedOsrm
{
    public const string MAP_DATE = '2026-12-24T01:02:03Z';

    private const array KMH = ['walk' => 4, 'ride' => 20];

    /** Whether it still knows distances, but stops when someone asks for a line. */
    public bool $breaksHalfway = false;

    public static function fake(): self
    {
        $osrm = new self;
        Http::preventStrayRequests();
        Http::fake(['http://127.0.0.1:*' => $osrm->answer(...)]);

        return $osrm;
    }

    private function answer(Request $request): PromiseInterface
    {
        [$service, , $network, $coordinates] = explode('/', trim((string) parse_url($request->url(), PHP_URL_PATH), '/'));

        if ($service === 'route') {
            return $this->breaksHalfway
                ? Http::response(['code' => 'InvalidQuery'], 400)
                : Http::response(['code' => 'Ok', 'routes' => [['geometry' => "{$network} {$coordinates}"]]]);
        }

        $places = array_map(fn (string $place): array => array_map(floatval(...), explode(',', $place)), explode(';', $coordinates));
        $pick = fn (string $name): array => array_map(fn (string $index): array => $places[(int) $index], explode(';', $request[$name]));
        [$from, $to] = [$pick('sources'), $pick('destinations')];

        $metres = array_map(fn (array $a): array => array_map(fn (array $b): float => hypot(
            ($b[0] - $a[0]) * 111_320 * cos(deg2rad(Square::LATITUDE)),
            ($b[1] - $a[1]) * 110_574,
        ), $to), $from);
        $street = fn (array $place): array => ['distance' => $place[1] < Square::LATITUDE - 0.2 ? 30_000.0 : 0.0];

        return Http::response([
            'code' => 'Ok',
            'data_version' => self::MAP_DATE,
            'sources' => array_map($street, $from),
            'destinations' => array_map($street, $to),
            'distances' => $metres,
            'durations' => array_map(fn (array $row): array => array_map(
                fn (float $distance): float => $distance / (self::KMH[$network] / 3.6), $row,
            ), $metres),
        ]);
    }
}
