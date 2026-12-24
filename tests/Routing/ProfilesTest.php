<?php

// What our own rules for walking and riding do, with the real OSRM. These tests
// need Docker and take longer, so they run apart: composer test:routing

use App\Travel\Routing\Network;
use App\Travel\Routing\Osrm;
use App\Travel\Routing\OsrmServer;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Support\Facades\File;
use Tests\Routing\InventedMap;

/** Other ports and another name, so these never touch a calculation that runs. */
function testServer(string $roads): OsrmServer
{
    return new OsrmServer(roads: $roads, ports: ['walk' => 5443, 'ride' => 5444], project: 'lintas-routing-test');
}

test('people walk and ride where they may', function () {
    [$through, $around] = [InventedMap::THROUGH, InventedMap::AROUND];
    $map = new InventedMap;
    $expected = [];

    // The way in the middle, and whether people walk through it, ride through it and ride back through it.
    foreach ([
        'a street' => [['highway' => 'residential'], $through, $through, $through],
        'a one-way street' => [['highway' => 'residential', 'oneway' => 'yes'], $through, $through, $around],
        'a one-way street the other way around' => [['highway' => 'residential', 'oneway' => '-1'], $through, $around, $through],
        'a main road' => [['highway' => 'primary'], $through, $through, $through],
        'a motorway' => [['highway' => 'motorway'], $around, $around, $around],
        'a road that is still being built' => [['highway' => 'construction'], $around, $around, $around],
        'a footpath' => [['highway' => 'footway'], $through, $around, $around],
        'steps' => [['highway' => 'steps'], $through, $around, $around],
        'one of our own corridors' => [['highway' => 'corridor', 'lintas' => 'corridor'], $through, $around, $around],
        'a street without pedestrians' => [['highway' => 'residential', 'foot' => 'no'], $around, $through, $through],
        'a street without motorcycles' => [['highway' => 'residential', 'motorcycle' => 'no'], $through, $around, $around],
        'a private road' => [['highway' => 'service', 'access' => 'private'], $around, $around, $around],
        // People walk through it, but it is no shortcut for traffic.
        'a private road on a campus' => [['highway' => 'service', 'access' => 'private'], $through, $around, $around, 'campus' => true],
        'a road for customers' => [['highway' => 'service', 'access' => 'customers'], $through, $around, $around],
        'an open gate' => [['highway' => 'residential'], $through, $through, $through, 'middle' => ['barrier' => 'gate']],
        'a closed gate' => [['highway' => 'residential'], $around, $around, $around, 'middle' => ['barrier' => 'gate', 'access' => 'no']],
        'a private gate' => [['highway' => 'residential'], $around, $around, $around, 'middle' => ['barrier' => 'gate', 'access' => 'private']],
        'a private gate of a campus' => [['highway' => 'residential'], $through, $through, $through, 'middle' => ['barrier' => 'gate', 'access' => 'private'], 'campus' => true],
        'a bollard' => [['highway' => 'residential'], $through, $around, $around, 'middle' => ['barrier' => 'bollard']],
        'a forbidden turn' => [['highway' => 'residential'], $through, $around, $through, 'noStraightOn' => true],
    ] as $name => $example) {
        $map->example($name, $example[0], $example['middle'] ?? [], $example['campus'] ?? false, $example['noStraightOn'] ?? false);
        $expected[$name] = ['walk' => $example[1], 'walk back' => $example[1], 'ride' => $example[2], 'ride back' => $example[3]];
    }

    $folder = storage_path('framework/testing/osrm');
    File::ensureDirectoryExists($folder);
    File::put("{$folder}/invented.osm.gz", gzencode($map->xml()));

    testServer("{$folder}/invented.osm.gz")->run($map->campuses(), function (Osrm $osrm) use ($map, $expected): void {
        $starts = array_map(fn (string $name): Point => $map->point($name, 's'), $map->names());
        $ends = array_map(fn (string $name): Point => $map->point($name, 'e'), $map->names());
        $tables = [
            'walk' => $osrm->table(Network::Walk, $starts, $ends),
            'walk back' => $osrm->table(Network::Walk, $ends, $starts),
            'ride' => $osrm->table(Network::Ride, $starts, $ends),
            'ride back' => $osrm->table(Network::Ride, $ends, $starts),
        ];

        $found = [];
        foreach ($map->names() as $index => $name) {
            $found[$name] = array_map(fn ($table): int => (int) round($table->metres($index, $index), -1), $tables);
        }
        expect($found)->toBe($expected);

        // A rider may start or end on a private road of a campus.
        $private = $osrm->table(Network::Ride, [$map->point('a private road on a campus', 's')], [$map->point('a private road on a campus', 'm')]);
        expect($private->metres(0, 0))->toEqualWithDelta(200, 2);

        // Walking is 4 km/h everywhere, riding 15 km/h on a street and 20 on a main road.
        $street = array_search('a street', $map->names(), true);
        $mainRoad = array_search('a main road', $map->names(), true);
        expect($tables['walk']->seconds($street, $street))->toEqualWithDelta(360, 2)
            ->and($tables['walk']->seconds($mainRoad, $mainRoad))->toEqualWithDelta(360, 2)
            ->and($tables['ride']->seconds($street, $street))->toEqualWithDelta(96, 2)
            ->and($tables['ride']->seconds($mainRoad, $mainRoad))->toEqualWithDelta(84, 2);

        // Between two pieces of town is no road, and far away is none at all.
        $nowhere = $osrm->table(Network::Walk, [$starts[0]], [$ends[1], Point::makeGeodetic(-6.9, 106.9)]);
        expect($nowhere->metres(0, 0))->toBeNull()
            ->and($nowhere->seconds(0, 0))->toBeNull()
            ->and($nowhere->metres(0, 1))->toBeNull();

        expect($nowhere->mapDate()?->toIso8601ZuluString())->toBe('2026-12-24T01:02:03Z');
    });
});

test('known routes in Bogor have about the right length', function () {
    testServer(base_path('data/seed/osm/roads.osm.gz'))->run(File::get(base_path('data/seed/osm/campuses.geojson')), function (Osrm $osrm): void {
        $cilibende = Point::makeGeodetic(-6.58961, 106.80580);
        $baranangsiang = Point::makeGeodetic(-6.59958, 106.80563);
        $dramaga = Point::makeGeodetic(-6.56243, 106.72745);
        $rides = $osrm->table(Network::Ride, [$cilibende, $baranangsiang, $dramaga], [$cilibende, $baranangsiang, $dramaga]);

        expect($rides->metres(0, 1))->toBeBetween(1200, 1800)
            // Jalan Raya Pajajaran is divided, so the way back is longer.
            ->and($rides->metres(1, 0))->toBeGreaterThan($rides->metres(0, 1) + 300)
            ->and($rides->metres(2, 0))->toBeBetween(12_000, 13_500)
            ->and($rides->seconds(2, 0) / 60)->toBeBetween(35, 45);

        // Two faculties in one long building, a kilometre apart along the paths of OpenStreetMap.
        $fapet = Point::makeGeodetic(-6.557731, 106.722497);
        $fpik = Point::makeGeodetic(-6.558029, 106.723594);
        expect($osrm->table(Network::Walk, [$fapet], [$fpik])->metres(0, 0))->toBeLessThan(250);

        // Text in the format that resources/js/map/polyline.ts reads.
        expect($osrm->line(Network::Ride, $cilibende, $baranangsiang))->toMatch('/^[?-~]{40,}$/');
    });
});
