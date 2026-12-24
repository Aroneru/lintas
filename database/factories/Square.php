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

    public static function point(float $east = 0, float $north = 0): Point
    {
        return Point::makeGeodetic(
            round(self::LATITUDE + $north / 110_574, 7),
            round(self::LONGITUDE + $east / (111_320 * cos(deg2rad(self::LATITUDE))), 7),
        );
    }

    public static function shape(float $size, float $east = 0, float $north = 0): MultiPolygon
    {
        return MultiPolygon::make([Polygon::make([LineString::make(self::corners($size, $east, $north), 4326)], 4326)], 4326);
    }

    /**
     * @return array{type: 'Polygon', coordinates: list<list<array{float, float}>>}
     */
    public static function geoJson(float $size, float $east = 0, float $north = 0): array
    {
        return ['type' => 'Polygon', 'coordinates' => [array_map(
            fn (Point $corner): array => [$corner->getLongitude(), $corner->getLatitude()],
            self::corners($size, $east, $north),
        )]];
    }

    /**
     * @return list<Point>
     */
    private static function corners(float $size, float $east, float $north): array
    {
        $half = $size / 2;

        return array_map(
            fn (array $corner): Point => self::point($east + $corner[0], $north + $corner[1]),
            [[-$half, -$half], [$half, -$half], [$half, $half], [-$half, $half], [-$half, -$half]],
        );
    }
}
