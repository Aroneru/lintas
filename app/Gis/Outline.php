<?php

namespace App\Gis;

use Clickbar\Magellan\Data\Geometries\MultiPolygon;
use Clickbar\Magellan\IO\Parser\Geojson\GeojsonParser;
use Closure;

/**
 * An outline as the browser sends it, in GeoJSON. It has one or more polygons,
 * each with an outer ring and maybe holes. A point is [longitude, latitude].
 */
final readonly class Outline
{
    /** About a centimetre. More digits say nothing about a building. */
    private const DECIMALS = 7;

    /**
     * @param  list<list<list<array{float, float}>>>  $polygons  Polygon, ring, point
     */
    private function __construct(private array $polygons) {}

    /**
     * @return self|null Null if it isn't a complete Polygon or MultiPolygon
     */
    public static function fromGeoJson(mixed $shape): ?self
    {
        $polygons = match (is_array($shape) ? $shape['type'] ?? null : null) {
            'Polygon' => [$shape['coordinates'] ?? null],
            'MultiPolygon' => $shape['coordinates'] ?? null,
            default => null,
        };

        $polygons = self::each($polygons, fn (mixed $rings): ?array => self::each($rings, self::ring(...)));

        return $polygons === null ? null : new self($polygons);
    }

    /**
     * @return list<array{float, float}>
     */
    public function points(): array
    {
        return array_merge(...array_merge(...$this->polygons));
    }

    public function toGeoJson(): string
    {
        return json_encode(['type' => 'MultiPolygon', 'coordinates' => $this->polygons], JSON_THROW_ON_ERROR);
    }

    public function toShape(): MultiPolygon
    {
        $shape = app(GeojsonParser::class)->parseMultiPolygon($this->polygons);
        assert($shape instanceof MultiPolygon);

        return $shape;
    }

    /**
     * A ring ends where it starts, so a triangle has four points.
     *
     * @return list<array{float, float}>|null
     */
    private static function ring(mixed $points): ?array
    {
        $ring = self::each($points, self::point(...));

        return $ring !== null && count($ring) >= 4 && $ring[0] === end($ring) ? $ring : null;
    }

    /**
     * @return array{float, float}|null
     */
    private static function point(mixed $point): ?array
    {
        $longitude = is_array($point) ? $point[0] ?? null : null;
        $latitude = is_array($point) ? $point[1] ?? null : null;

        return (is_int($longitude) || is_float($longitude)) && (is_int($latitude) || is_float($latitude))
            ? [round($longitude, self::DECIMALS), round($latitude, self::DECIMALS)]
            : null;
    }

    /**
     * @template T of array<mixed>
     *
     * @param  Closure(mixed): (T|null)  $read
     * @return list<T>|null Null if there is nothing, or if one of them can't be read
     */
    private static function each(mixed $items, Closure $read): ?array
    {
        if (! is_array($items) || ! array_is_list($items) || $items === []) {
            return null;
        }

        $result = [];
        foreach ($items as $item) {
            $result[] = $read($item);
        }

        return in_array(null, $result, true) ? null : $result;
    }
}
