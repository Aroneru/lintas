<?php

use App\Enums\Role;
use App\Gis\Enums\ShapeSource;
use App\Gis\MapPreview;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use Database\Factories\Square;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'contoh', 'sort_order' => 1]);
    $this->actingAs(User::factory()->withRole(Role::Student)->create());
});

/**
 * The paths of a drawing by their id, each with the number of shapes in it.
 *
 * @return array<string, int>
 */
function drawnShapes(string $svg): array
{
    $shapes = [];

    foreach (simplexml_load_string($svg)->path as $path) {
        $shapes[(string) $path['id']] = substr_count((string) $path['d'], 'M');
    }

    return $shapes;
}

it('draws a campus, which a slow phone shows until its map is ready', function () {
    Zone::factory()->for($this->campus)->create(['shape' => Square::shape(300, east: -200)]);
    Zone::factory()->for($this->campus)->create(['shape' => Square::shape(300, east: 200), 'shape_source' => ShapeSource::Estimate]);
    // The campus itself, which the map doesn't draw as a zone either.
    Zone::factory()->for($this->campus)->create(['shape' => Square::shape(1000), 'shape_source' => ShapeSource::Campus]);
    Building::factory()->for($this->campus)->create(['shape' => Square::shape(20, east: 100)]);
    Building::factory()->for($this->campus)->create(['shape' => Square::shape(20, north: 100)]);
    Building::factory()->create();
    $version = app(MapPreview::class)->version($this->campus);

    $this->get('/map/contoh')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('preview', "/map/contoh/preview.svg?v={$version}"));

    $response = $this->get("/map/contoh/preview.svg?v={$version}")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml')
        ->assertHeader('Content-Security-Policy', "default-src 'none'");
    $svg = simplexml_load_string($response->getContent());
    [$left, $top, $width, $height] = explode(' ', (string) $svg['viewBox']);

    expect(drawnShapes($response->getContent()))->toBe(['outline' => 1, 'zones' => 1, 'estimates' => 1, 'buildings' => 2])
        // A square kilometre, in the metres of the map's projection, with a
        // little room for the lines along its edges.
        ->and([$left, $top])->toBe(['0', '0'])
        ->and((int) $width)->toBeBetween(1000, 1050)
        ->and((int) $height)->toBeBetween(1000, 1050)
        // The address changes with the drawing, so the browser can keep it.
        ->and($response->headers->hasCacheControlDirective('private'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('immutable'))->toBeTrue()
        ->and($response->headers->getCacheControlDirective('max-age'))->toBe('31536000');
});

it('asks for the drawing first, before the scripts take every connection', function () {
    $version = app(MapPreview::class)->version($this->campus);

    $this->get('/map/contoh')->assertSee(
        "<link rel=\"preload\" as=\"image\" href=\"/map/contoh/preview.svg?v={$version}\" fetchpriority=\"high\">",
        false,
    );
});

it('draws only the outline of a campus without places', function () {
    $response = $this->get('/map/contoh/preview.svg?v='.app(MapPreview::class)->version($this->campus));

    expect(drawnShapes($response->getContent()))->toBe(['outline' => 1]);
});

it('gives the drawing a new address whenever the campus or one of its places changes', function () {
    $preview = app(MapPreview::class);
    $zone = Zone::factory()->for($this->campus)->create();
    $building = Building::factory()->for($this->campus)->create();
    $versions = [$preview->version($this->campus)];

    $changes = [
        fn () => $building->update(['shape' => Square::shape(30)]),
        fn () => Building::factory()->for($this->campus)->create(),
        fn () => $building->delete(),
        fn () => $zone->update(['shape' => Square::shape(250)]),
        fn () => $this->campus->update(['shape' => Square::shape(1200)]),
    ];

    foreach ($changes as $change) {
        $this->travel(1)->second();
        $change();
        $versions[] = $preview->version($this->campus);
    }

    expect(array_unique($versions))->toHaveCount(count($changes) + 1);
});

it('still answers at an old address, with a drawing the browser may not keep', function () {
    $response = $this->get('/map/contoh/preview.svg?v=lama')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/svg+xml');

    expect($response->headers->hasCacheControlDirective('no-cache'))->toBeTrue()
        ->and($response->headers->hasCacheControlDirective('immutable'))->toBeFalse();
});

it('knows no drawing of a campus that does not exist', function () {
    $this->get('/map/tidak-ada/preview.svg')->assertNotFound();
});
