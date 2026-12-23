<?php

use App\Enums\Role;
use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use Database\Factories\Square;

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'contoh', 'sort_order' => 1]);
    $this->actingAs(User::factory()->withRole(Role::Student)->create());
});

/** The drawing that comes with the map page, as the browser reads it. */
function drawingOnPage(string $campus): string
{
    $preview = test()->get("/map/{$campus}")->viewData('page')['props']['preview'];

    expect($preview)->toStartWith('data:image/svg+xml,');

    return rawurldecode(substr($preview, strlen('data:image/svg+xml,')));
}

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

it('sends a drawing of the campus with its page, which a slow phone shows until the map is ready', function () {
    Zone::factory()->for($this->campus)->create(['shape' => Square::shape(300, east: -200)]);
    Zone::factory()->for($this->campus)->create(['shape' => Square::shape(300, east: 200), 'shape_source' => ShapeSource::Estimate]);
    // The campus itself, which the map doesn't draw as a zone either.
    Zone::factory()->for($this->campus)->create(['shape' => Square::shape(1000), 'shape_source' => ShapeSource::Campus]);
    Building::factory()->for($this->campus)->create(['shape' => Square::shape(20, east: 100)]);
    Building::factory()->for($this->campus)->create(['shape' => Square::shape(20, north: 100)]);
    Building::factory()->create();

    $drawing = drawingOnPage('contoh');
    $svg = simplexml_load_string($drawing);
    [$left, $top, $width, $height] = explode(' ', (string) $svg['viewBox']);

    expect(drawnShapes($drawing))->toBe(['outline' => 1, 'zones' => 1, 'estimates' => 1, 'buildings' => 2])
        // A square kilometre, in the metres of the map's projection, with a
        // little room for the lines along its edges.
        ->and([$left, $top])->toBe(['0', '0'])
        ->and((int) $width)->toBeBetween(1000, 1050)
        ->and((int) $height)->toBeBetween(1000, 1050);
});

it('draws only the outline of a campus without places', function () {
    expect(drawnShapes(drawingOnPage('contoh')))->toBe(['outline' => 1]);
});

it('writes the drawing so that it fits in the address of a picture', function () {
    Zone::factory()->for($this->campus)->create(['shape' => Square::shape(300)]);
    Building::factory()->for($this->campus)->create(['shape' => Square::shape(20)]);

    $preview = $this->get('/map/contoh')->viewData('page')['props']['preview'];

    // A "#" would end the address there, and each '"' would take six
    // characters in the page.
    expect($preview)->not->toContain('#')
        ->and($preview)->not->toContain('"');
});
