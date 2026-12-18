<?php

use App\Gis\Actions\AssignZones;
use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use Database\Factories\Square;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->campus = Campus::factory()->create();
});

it('picks the smallest zone around a building, and none outside every zone', function () {
    Zone::factory()->for($this->campus)->create(['code' => 'BESAR', 'shape' => Square::shape(400)]);
    $small = Zone::factory()->for($this->campus)->create(['code' => 'KECIL', 'shape' => Square::shape(100)]);
    $inside = Building::factory()->for($this->campus)->create();
    $outside = Building::factory()->for($this->campus)->create(['shape' => Square::shape(20, east: 300)]);

    expect(app(AssignZones::class)->handle($this->campus))->toBe(1)
        ->and($inside->fresh()->zone_id)->toBe($small->id)
        ->and($outside->fresh()->zone_id)->toBeNull();

    // Nothing to do the second time.
    expect(app(AssignZones::class)->handle($this->campus))->toBe(0);
});

it('also counts a building just outside a zone, up to 40 metres', function () {
    $zone = Zone::factory()->for($this->campus)->create(['shape' => Square::shape(100)]);
    $near = Building::factory()->for($this->campus)->create(['shape' => Square::shape(20, east: 50 + 35)]);
    $far = Building::factory()->for($this->campus)->create(['shape' => Square::shape(20, east: 50 + 45)]);

    app(AssignZones::class)->handle($this->campus);

    expect($near->fresh()->zone_id)->toBe($zone->id)->and($far->fresh()->zone_id)->toBeNull();
});

it('looks at a point inside the building, not at its middle', function () {
    // An L with arms of 10 by 100 m. Its middle is in the courtyard, which is another zone.
    $building = Building::factory()->for($this->campus)->create([
        'shape' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((106.8 -6.6, 106.8009 -6.6, 106.8009 -6.59991, 106.80009 -6.59991, 106.80009 -6.5991, 106.8 -6.5991, 106.8 -6.6))', 4326))"),
    ]);
    Zone::factory()->for($this->campus)->create(['code' => 'HALAMAN', 'shape' => Square::shape(20, east: 29, north: 29)]);
    $zone = Zone::factory()->for($this->campus)->create(['shape' => Square::shape(300, east: 50, north: 50)]);

    app(AssignZones::class)->handle($this->campus);

    expect($building->fresh()->zone_id)->toBe($zone->id);
});

it('ignores zones of other campuses', function () {
    Zone::factory()->create();
    $building = Building::factory()->for($this->campus)->create();

    app(AssignZones::class)->handle($this->campus);

    expect($building->fresh()->zone_id)->toBeNull();
});

it('moves the zone of an undivided campus along with the campus', function () {
    $follows = Zone::factory()->for($this->campus)->create(['shape' => $this->campus->shape, 'shape_source' => ShapeSource::Campus]);
    $drawn = Zone::factory()->for($this->campus)->create(['shape_source' => ShapeSource::Manual]);
    $before = $drawn->shape;
    $this->campus->update(['shape' => Square::shape(800)]);

    app(AssignZones::class)->handle($this->campus);

    expect($follows->fresh()->shape)->toEqual(Square::shape(800))
        ->and($drawn->fresh()->shape)->toEqual($before);
});
