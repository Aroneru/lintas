<?php

namespace Database\Factories;

use Clickbar\Magellan\Data\Geometries\LineString;
use Clickbar\Magellan\Data\Geometries\MultiPolygon;
use Clickbar\Magellan\Data\Geometries\Point;
use Clickbar\Magellan\Data\Geometries\Polygon;

/**
 * Simple shapes for tests. Places are given in metres east and north of one
 * point in Bogor, so a test can say "a building of 20 m, 100 m to the east".
 */
final class Square
{
    public const LATITUDE = -6.6;

    public const LONGITUDE = 106.8;

    public static function shape(float $size, float $east = 0, float $north = 0): MultiPolygon
    {
        $ring = array_map(
            fn (array $point): Point => Point::makeGeodetic($point[1], $point[0]),
            self::geoJson($size, $east, $north)['coordinates'][0],
        );

        return MultiPolygon::make([Polygon::make([LineString::make($ring, 4326)], 4326)], 4326);
    }

    /**
     * @return array{type: 'Polygon', coordinates: list<list<array{float, float}>>}
     */
    public static function geoJson(float $size, float $east = 0, float $north = 0): array
    {
        $half = $size / 2;
        $corners = [[-$half, -$half], [$half, -$half], [$half, $half], [-$half, $half], [-$half, -$half]];

        return ['type' => 'Polygon', 'coordinates' => [array_map(fn (array $corner): array => [
            round(self::LONGITUDE + ($east + $corner[0]) / (111_320 * cos(deg2rad(self::LATITUDE))), 7),
            round(self::LATITUDE + ($north + $corner[1]) / 110_574, 7),
        ], $corners)]];
    }
}
