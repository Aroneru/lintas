<?php

namespace Tests\Routing;

use Clickbar\Magellan\Data\Geometries\Point;

/**
 * A map with one small piece of town per example, a kilometre apart:
 *
 *     c ----------- d        The way from a to b is the one to test. Around it
 *     |             |        leads a normal street. Start to end is 400 m
 * s - a ---- m ---- b - e    through a and b, and 800 m around.
 */
final class InventedMap
{
    public const int THROUGH = 400;

    public const int AROUND = 800;

    private const array PLACES = [
        's' => [-100, 0], 'a' => [0, 0], 'm' => [100, 0], 'b' => [200, 0], 'e' => [300, 0], 'c' => [0, 200], 'd' => [200, 200],
    ];

    /** @var list<string> */
    private array $nodes = [];

    /** @var list<string> */
    private array $ways = [];

    /** @var list<string> */
    private array $relations = [];

    /** @var list<array<string, mixed>> */
    private array $campuses = [];

    /** @var array<string, int> Example => how many kilometres east it is */
    private array $examples = [];

    /**
     * @param  array<string, string>  $way  Tags of the way from a to b
     * @param  array<string, string>  $middle  Tags of the point m, such as a gate
     * @param  bool  $campus  Whether a, m and b are on a campus
     * @param  bool  $noStraightOn  Whether a sign at a forbids going straight on
     */
    public function example(string $name, array $way, array $middle = [], bool $campus = false, bool $noStraightOn = false): void
    {
        $km = $this->examples[$name] = count($this->examples);
        $id = fn (string $place): int => $km * 10 + array_search($place, array_keys(self::PLACES), true) + 1;

        foreach (array_keys(self::PLACES) as $place) {
            $point = $this->point($name, $place);
            $this->nodes[] = sprintf(
                '<node id="%d" lat="%.7F" lon="%.7F">%s</node>',
                $id($place), $point->getLatitude(), $point->getLongitude(), $this->tags($place === 'm' ? $middle : []),
            );
        }

        $street = ['highway' => 'residential'];
        foreach ([['sa', $street], ['amb', $way], ['be', $street], ['acdb', $street]] as $index => [$places, $tags]) {
            $points = implode('', array_map(fn (string $place): string => "<nd ref=\"{$id($place)}\"/>", str_split($places)));
            $this->ways[] = sprintf('<way id="%d">%s%s</way>', $km * 10 + $index + 1, $points, $this->tags($tags));
        }

        if ($noStraightOn) {
            $this->relations[] = sprintf(
                '<relation id="%d"><member type="way" ref="%d" role="from"/><member type="node" ref="%d" role="via"/><member type="way" ref="%d" role="to"/>%s</relation>',
                $km + 1, $km * 10 + 1, $id('a'), $km * 10 + 2, $this->tags(['type' => 'restriction', 'restriction' => 'no_straight_on']),
            );
        }

        if ($campus) {
            $corners = array_map(fn (array $corner): Point => $this->at($km, ...$corner), [[-20, -20], [220, -20], [220, 20], [-20, 20], [-20, -20]]);
            $this->campuses[] = [
                'type' => 'Feature',
                'properties' => ['campus' => $name],
                'geometry' => ['type' => 'Polygon', 'coordinates' => [array_map(fn (Point $p): array => [$p->getLongitude(), $p->getLatitude()], $corners)]],
            ];
        }
    }

    public function point(string $example, string $place): Point
    {
        return $this->at($this->examples[$example], ...self::PLACES[$place]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->examples);
    }

    public function campuses(): string
    {
        return json_encode(['type' => 'FeatureCollection', 'features' => $this->campuses], JSON_THROW_ON_ERROR);
    }

    public function xml(): string
    {
        return implode("\n", [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<osm version="0.6">',
            '<meta osm_base="2026-12-24T01:02:03Z"/>',
            ...$this->nodes,
            ...$this->ways,
            ...$this->relations,
            '</osm>',
        ]);
    }

    private function at(int $km, int $east, int $north): Point
    {
        return Point::makeGeodetic(-6.6 + $north / 110_574, 106.8 + ($km * 1000 + $east) / (111_320 * cos(deg2rad(-6.6))));
    }

    /**
     * @param  array<string, string>  $tags
     */
    private function tags(array $tags): string
    {
        return implode('', array_map(fn (string $key, string $value): string => "<tag k=\"{$key}\" v=\"{$value}\"/>", array_keys($tags), $tags));
    }
}
