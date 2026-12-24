<?php

use App\Gis\Enums\Region;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Travel\Actions\CalculateRoutes;
use App\Travel\Models\TravelPoint;
use App\Travel\Models\TravelRoute;
use App\Travel\PickupPoint;
use App\Travel\Routing\Network;
use App\Travel\Routing\Osrm;
use Database\Factories\Square;
use Illuminate\Http\Client\RequestException;
use Tests\Feature\Travel\InventedOsrm;

beforeEach(function () {
    $this->osrm = InventedOsrm::fake();
    $this->west = Campus::factory()->create(['code' => 'barat', 'sort_order' => 1]);
    $this->east = Campus::factory()->create(['code' => 'timur', 'sort_order' => 2]);
});

/** Places are in metres east of one point in Bogor. */
function zoneAt(Campus $campus, float $east, float $north = 0): Zone
{
    return Zone::factory()->for($campus)->create(['shape' => Square::shape(100, $east, $north)]);
}

function pickupAt(string $campus, string $name, float $east): PickupPoint
{
    return new PickupPoint($campus, $name, Square::point($east));
}

function calculateRoutes(PickupPoint ...$pickupPoints): void
{
    app(CalculateRoutes::class)->handle(new Osrm(['walk' => 1, 'ride' => 2]), $pickupPoints);
}

it('rides between the pick-up points that make the whole trip fastest', function () {
    $from = zoneAt($this->west, 0);
    $to = zoneAt($this->east, 10_000);

    calculateRoutes(
        pickupAt('barat', 'Pintu yang dekat', -100),
        pickupAt('barat', 'Pintu yang searah', 110),
        pickupAt('timur', 'Pintu timur', 9_900),
        pickupAt('timur', 'Pintu belakang', 10_300),
    );

    // The walk of 10 km isn't there, so this is the only route.
    $route = TravelRoute::where(['from_zone_id' => $from->id, 'to_zone_id' => $to->id])->sole();

    expect($route->network)->toBe(Network::Ride)
        ->and($route->steps)->toEqual([
            ['by' => 'walk', 'to' => 'Pintu yang searah', 'metres' => 110, 'seconds' => null],
            ['by' => 'ride', 'to' => 'Pintu timur', 'metres' => 9_790, 'seconds' => 1_762],
            ['by' => 'walk', 'to' => null, 'metres' => 100, 'seconds' => null],
        ])
        ->and($route->lines)->toHaveCount(3)
        ->and($route->lines[1])->toStartWith('ride ');
});

it('only walks inside a campus', function () {
    $from = zoneAt($this->west, 0);
    $to = zoneAt($this->west, 400);

    calculateRoutes(pickupAt('barat', 'Pintu', 200));

    expect(TravelRoute::count())->toBe(2)
        ->and(TravelRoute::whereBelongsTo($from, 'from')->sole()->steps)
        ->toEqual([['by' => 'walk', 'to' => null, 'metres' => 400, 'seconds' => null]])
        ->and(TravelRoute::whereBelongsTo($to, 'from')->sole()->network)->toBe(Network::Walk);
});

it('offers walks between campuses up to 5 km', function () {
    zoneAt($this->west, 0);
    $near = zoneAt($this->east, 4_990);
    zoneAt($this->east, 5_010, 100);

    calculateRoutes();

    expect(TravelRoute::whereBelongsTo($this->west->zones()->sole(), 'from')->sole()->to_zone_id)->toBe($near->id);
});

it('has no routes to another region, or to a place without streets', function () {
    zoneAt($this->west, 0);
    $otherRegion = Campus::factory()->create(['region' => Region::Sukabumi]);
    zoneAt($otherRegion, 300);
    $withoutStreets = zoneAt($this->east, 0, -40_000);

    calculateRoutes(pickupAt('barat', 'Pintu', 0), pickupAt('timur', 'Pintu', 100));

    expect(TravelRoute::count())->toBe(0)
        ->and(TravelPoint::count())->toBe(3)
        ->and(TravelPoint::whereBelongsTo($withoutStreets)->exists())->toBeTrue();
});

it('remembers when it ran and how old the map is', function () {
    zoneAt($this->west, 0);
    $this->freezeSecond();

    calculateRoutes();

    $point = TravelPoint::sole();
    expect($point->calculated_at->equalTo(now()))->toBeTrue()
        ->and($point->map_date->equalTo(InventedOsrm::MAP_DATE))->toBeTrue();
});

it('replaces the routes from before, but keeps them when it fails halfway', function () {
    zoneAt($this->west, 0);
    zoneAt($this->west, 400);
    calculateRoutes();
    $before = TravelRoute::orderBy('id')->get()->toArray();

    zoneAt($this->west, 800);
    $this->osrm->breaksHalfway = true;

    expect(fn () => calculateRoutes())->toThrow(RequestException::class)
        ->and(TravelRoute::orderBy('id')->get()->toArray())->toBe($before)
        ->and(TravelPoint::count())->toBe(2);

    $this->osrm->breaksHalfway = false;
    calculateRoutes();

    expect(TravelRoute::count())->toBe(6)->and(TravelPoint::count())->toBe(3);
});

it('leaves no routes behind when a zone is deleted', function () {
    zoneAt($this->west, 0);
    $zone = zoneAt($this->west, 400);
    calculateRoutes();

    $zone->delete();

    expect(TravelRoute::count())->toBe(0)->and(TravelPoint::count())->toBe(1);
});
