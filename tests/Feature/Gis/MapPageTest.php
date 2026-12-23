<?php

use App\Academic\Models\Room;
use App\Enums\Role;
use App\Gis\MapData;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Gate;
use App\Gis\Models\Zone;
use App\Models\User;
use Clickbar\Magellan\Data\Geometries\Point;
use Database\Factories\Square;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'contoh', 'name' => 'Kampus Contoh', 'sort_order' => 1]);
    $this->student = User::factory()->withRole(Role::Student)->create();
});

it('sends guests to the login page', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/map', '/map/contoh', '/map/data']);

it('opens the first campus', function () {
    Campus::factory()->create(['sort_order' => 2]);

    $this->actingAs($this->student)->get('/map')->assertRedirect('/map/contoh');
    $this->get('/map/tidak-ada')->assertNotFound();
});

it('shows a campus in the language of the page', function () {
    $this->actingAs($this->student)->get('/map/contoh')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('map/index')
        ->where('campus.name', 'Kampus Contoh')
        ->where('campus.main_units', 'Fakultas Contoh')
        ->where('campus.area_m2', fn (int $area) => abs($area - 1_000_000) < 2000)
        ->where('campus.shape.type', 'MultiPolygon')
        ->has('campuses', 1)
        ->where('tiles.url', config('lintas.map.tiles.url'))
        ->missing('places'));

    $this->withCookie('locale', 'en')->get('/map/contoh')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('campus.main_units', 'Example Faculty'));
});

it('lets the browser connect to the tile server early', function (string $tiles, ?string $server) {
    config(['lintas.map.tiles.url' => $tiles]);

    $page = $this->actingAs($this->student)->get('/map/contoh')->assertOk();

    $server === null
        ? $page->assertDontSee('rel="preconnect"', false)
        : $page->assertSee("<link rel=\"preconnect\" href=\"{$server}\">", false);
})->with([
    'one server' => ['https://tile.example.test/{z}/{x}/{y}.png', 'https://tile.example.test'],
    'several servers' => ['https://{s}.example.test:8443/{z}/{x}/{y}.png', 'https://a.example.test:8443'],
    'our own server' => ['/tiles/{z}/{x}/{y}.png', null],
]);

it('sends the places after the page, with only what the map needs', function () {
    $zone = Zone::factory()->for($this->campus)->create(['code' => 'A', 'name' => 'Zona A']);
    $building = Building::factory()->for($this->campus)->for($zone)->create(['name' => 'Gedung Satu', 'osm_id' => 'way/1']);
    Building::factory()->for($this->campus)->create(['name' => null]);
    Building::factory()->create();
    Room::factory()->for($building)->count(2)->create();
    Gate::create(['campus_id' => $this->campus->id, 'osm_id' => 'node/1', 'name' => 'Gerbang Utama', 'kind' => 'gate', 'position' => 'boundary', 'location' => Point::makeGeodetic(-6.6, 106.8)]);

    $this->actingAs($this->student)->get('/map/contoh')->assertInertia(fn (AssertableInertia $page) => $page
        ->loadDeferredProps(fn (AssertableInertia $page) => $page
            ->has('places.zones', 1)
            ->where('places.zones.0.code', 'A')
            ->has('places.buildings', 2)
            ->has('places.buildings.0', fn (AssertableInertia $row) => $row
                ->where('id', $building->id)
                ->where('zone_id', $zone->id)
                ->where('name', 'Gedung Satu')
                ->where('area_m2', fn (int $area) => abs($area - 400) < 5)
                ->where('shape_source', 'osm')
                ->where('updated_at', $building->updated_at->toDateTimeString())
                ->whereType('shape', 'string')
                ->where('shape', fn (string $shape) => json_decode($shape)->type === 'MultiPolygon'))
            ->missing('places.buildings.1.name')
            ->where('places.gates.0.location', [106.8, -6.6])
            ->where('places.rooms', [$building->id => 2])));
});

it('sends the shapes of places as text, which the browser copies much faster', function () {
    Zone::factory()->for($this->campus)->create();
    Building::factory()->for($this->campus)->create();
    $map = app(MapData::class);
    $places = $map->places($this->campus);

    expect($places)->toBeInstanceOf(stdClass::class)
        ->and($places->zones[0]->shape)->toBeString()->toBeJson()
        ->and($places->buildings[0]->shape)->toBeString()->toBeJson()
        // Inertia looks inside every array for values that load later. With
        // thousands of coordinates that made the map seconds slower.
        ->and($map->outline($this->campus)->shape)->toBeInstanceOf(stdClass::class);
});

it('measures the distance between campuses in a straight line', function () {
    Campus::factory()->create(['sort_order' => 2, 'name' => 'Kampus Kedua', 'shape' => Square::shape(500, east: 3000, north: 4000)]);

    $this->actingAs($this->student)->get('/map/contoh')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('campuses', 2)
        ->where('campuses.0.next_km', fn (float|int $km) => (float) $km === 5.0)
        ->where('campuses.1.next_km', null));
});

it('shares the OpenStreetMap data under its own license, without rooms', function () {
    $building = Building::factory()->for($this->campus)->create(['name' => 'Gedung Satu', 'osm_id' => 'way/1']);
    Room::factory()->for($building)->create(['code' => 'R-RAHASIA']);

    $response = $this->actingAs($this->student)->get('/map/data')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/geo+json')
        ->assertDownload('lintas-osm.geojson');

    $data = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    expect($data)
        ->type->toBe('FeatureCollection')
        ->license->toContain('ODbL')
        ->attribution->toContain('OpenStreetMap')
        ->features->toHaveCount(2)
        ->and($data['features'][1]['properties'])->toBe(['kind' => 'building', 'campus' => 'contoh', 'name' => 'Gedung Satu', 'osm_id' => 'way/1', 'shape_source' => 'osm'])
        ->and($response->getContent())->not->toContain('RAHASIA');
});

it('leaves invented names out of what it shares', function () {
    Building::factory()->for($this->campus)->create(['name' => 'Gedung Fiktif A', 'name_invented' => true, 'osm_id' => 'way/2']);

    $data = json_decode($this->actingAs($this->student)->get('/map/data')->getContent(), true, flags: JSON_THROW_ON_ERROR);

    expect($data['features'][1]['properties'])->toBe(['kind' => 'building', 'campus' => 'contoh', 'osm_id' => 'way/2', 'shape_source' => 'osm']);
});
