<?php

use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Travel\Models\TravelPoint;
use App\Travel\ReferencePoints;
use Database\Factories\Square;

beforeEach(function () {
    $this->zone = Zone::factory()->for(Campus::factory())->create(['shape' => Square::shape(400)]);
});

/** A square building in the zone, with its middle some metres east of the zone's. */
function buildingAt(Zone $zone, float $east, float $size, string $kind = 'university'): Building
{
    return Building::factory()->for($zone->campus)->for($zone)->create(['shape' => Square::shape($size, $east), 'kind' => $kind]);
}

function referencePoint(Zone $zone): TravelPoint
{
    return app(ReferencePoints::class)->current()[$zone->id];
}

it('starts at the building with the shortest way to all others, where large ones count more', function () {
    buildingAt($this->zone, -100, 20);
    buildingAt($this->zone, 0, 20);
    $large = buildingAt($this->zone, 100, 60);

    $point = referencePoint($this->zone);

    expect($point->building_id)->toBe($large->id)
        ->and($point->location->getLongitude())->toEqualWithDelta(Square::point(100)->getLongitude(), 0.00001);
});

it('never starts at a shop, a hotel or a roof', function (string $kind) {
    $faculty = buildingAt($this->zone, 0, 30);
    buildingAt($this->zone, 100, 150, $kind);

    expect(referencePoint($this->zone)->building_id)->toBe($faculty->id);
})->with(['commercial', 'retail', 'hotel', 'roof']);

it('only starts at a shed when there is nothing else', function () {
    $shed = buildingAt($this->zone, 0, 10);
    expect(referencePoint($this->zone)->building_id)->toBe($shed->id);

    buildingAt($this->zone, 60, 20);
    $far = buildingAt($this->zone, -100, 40);
    expect(referencePoint($this->zone)->building_id)->toBe($far->id);
});

it('starts somewhere inside a zone without buildings', function () {
    $point = referencePoint($this->zone);

    expect($point->building_id)->toBeNull()
        ->and($point->location->getLatitude())->toEqualWithDelta(Square::LATITUDE, 0.0018);
});

it('knows which zones changed since the routes were calculated', function () {
    $outdated = fn (): array => app(ReferencePoints::class)->outdated();
    $building = buildingAt($this->zone, 0, 20);
    expect($outdated())->toBe([$this->zone->id]);

    referencePoint($this->zone)->fill(['calculated_at' => now()])->save();
    expect($outdated())->toBe([]);

    $building->update(['shape' => Square::shape(20, 24)]);
    expect($outdated())->toBe([]);

    $building->update(['shape' => Square::shape(20, 26)]);
    expect($outdated())->toBe([$this->zone->id]);
});
