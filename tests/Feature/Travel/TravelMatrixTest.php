<?php

use App\Gis\Enums\Region;
use App\Travel\EnteredTime;
use App\Travel\Enums\Mode;
use App\Travel\Enums\Origin;
use App\Travel\Enums\PartKind;
use App\Travel\Models\TravelSettings;
use App\Travel\Part;
use App\Travel\TravelMatrix;
use App\Travel\Trip;

// Zones 1 and 2 are on one campus, 3 is on another one in Bogor, 4 is in Sukabumi.

/**
 * @param  array<string, array<string, list<array<string, mixed>>>>  $routes  "1>3" => network => steps
 * @param  array<string, array<string, list<EnteredTime>>>  $entered  "1>3" => mode => values
 * @param  array<string, mixed>  $settings
 */
function travelMatrix(array $routes = [], array $entered = [], array $settings = []): TravelMatrix
{
    $byZones = function (array $values): array {
        $result = [];
        foreach ($values as $pair => $value) {
            [$from, $to] = explode('>', $pair);
            $result[(int) $from][(int) $to] = $value;
        }

        return $result;
    };

    return new TravelMatrix([
        1 => ['campus' => 10, 'region' => Region::Bogor],
        2 => ['campus' => 10, 'region' => Region::Bogor],
        3 => ['campus' => 20, 'region' => Region::Bogor],
        4 => ['campus' => 30, 'region' => Region::Sukabumi],
    ], $byZones($routes), $byZones($entered), new TravelSettings([
        'walk_kmh' => 4,
        'pickup_minutes' => 5,
        'peak_minutes_per_km' => 1.5,
        'buffer_between' => 5,
        'buffer_within' => 2,
        'same_zone_minutes' => 3,
        ...$settings,
    ]));
}

function walkSteps(int $metres, ?string $to = null): array
{
    return ['by' => 'walk', 'to' => $to, 'metres' => $metres, 'seconds' => null];
}

function rideSteps(int $walk, int $metres, int $seconds, int $walkThere): array
{
    return [walkSteps($walk, 'Gerbang'), ['by' => 'ride', 'to' => 'Pintu', 'metres' => $metres, 'seconds' => $seconds], walkSteps($walkThere)];
}

/** The example of docs/research/04-travel-times.md: from Cilibende to Baranangsiang. */
function exampleRoute(): array
{
    return ['1>3' => ['walk' => [walkSteps(1_800)], 'ride' => rideSteps(200, 1_520, 274, 333)]];
}

/** @return list<string> Such as "walk 3" */
function partsOf(Trip $trip): array
{
    return array_map(fn (Part $part): string => "{$part->kind->value} {$part->minutes}", $trip->parts);
}

it('gives the example of the research, with its parts', function () {
    $matrix = travelMatrix(exampleRoute());

    $normal = $matrix->gap(1, 3, peak: false);
    expect($normal->minutes())->toBe(23)
        ->and($normal->buffer)->toBe(5)
        ->and($normal->trip->mode)->toBe(Mode::Ojol)
        ->and($normal->trip->origin)->toBe(Origin::Computed)
        ->and(partsOf($normal->trip))->toBe(['walk 3', 'pickup 5', 'ride 5', 'walk 5'])
        ->and(array_column($normal->trip->parts, 'to'))->toBe(['Gerbang', null, 'Pintu', null]);

    $peak = $matrix->gap(1, 3, peak: true);
    expect($peak->minutes())->toBe(25)
        ->and(partsOf($peak->trip))->toBe(['walk 3', 'pickup 5', 'ride 7', 'walk 5']);

    expect($matrix->trip(1, 3, Mode::Walk, peak: false)->minutes())->toBe(27);
});

it('rounds the total up, and the parts so that they add up to it', function () {
    mt_srand(7);

    foreach (range(1, 300) as $ignored) {
        [$walk, $metres, $seconds, $walkThere] = [mt_rand(0, 1500), mt_rand(100, 14_000), mt_rand(30, 3000), mt_rand(0, 1500)];
        $matrix = travelMatrix(['1>3' => ['ride' => rideSteps($walk, $metres, $seconds, $walkThere)]]);
        $exact = [$walk * 60 / 4000, 5, $seconds / 60, $walkThere * 60 / 4000];

        $trip = $matrix->trip(1, 3, Mode::Ojol, peak: false);
        expect($trip->minutes())->toBe((int) ceil(round(array_sum($exact), 6)))
            ->and($matrix->trip(1, 3, Mode::Ojol, peak: true)->minutes())->toBe($trip->minutes() + (int) round($metres * 1.5 / 1000));

        foreach ($trip->parts as $index => $part) {
            expect(abs($part->minutes - $exact[$index]))->toBeLessThan(1);
        }
    }
});

it('lets the faster of walking and ojol set the limit', function () {
    // By ojol always 9 minutes: 5 for the pick-up, 2 for the ride and 2 on foot.
    $routes = fn (int $walk): array => ['1>3' => ['walk' => [walkSteps($walk)], 'ride' => rideSteps(67, 600, 120, 66)]];
    $mode = fn (int $walk, bool $peak): Mode => travelMatrix($routes($walk))->gap(1, 3, $peak)->trip->mode;

    // 9 and 10 minutes on foot. When both are equal, nobody has to pay for a ride.
    expect($mode(600, false))->toBe(Mode::Walk)
        ->and($mode(640, false))->toBe(Mode::Ojol)
        // In peak hours the ride takes a minute longer.
        ->and($mode(640, true))->toBe(Mode::Walk);
});

it('takes cars and angkot from the same ride, and buses only when someone entered them', function () {
    $matrix = travelMatrix(['1>3' => ['ride' => rideSteps(0, 15_000, 45 * 60, 0)]]);
    $minutes = fn (Mode $mode, bool $peak): ?int => $matrix->trip(1, 3, $mode, $peak)?->minutes();

    // The numbers that IPB advises for 15 km, with 5 minutes for the pick-up.
    expect([$minutes(Mode::Ojol, false), $minutes(Mode::Ojol, true)])->toBe([50, 73])
        ->and([$minutes(Mode::Car, false), $minutes(Mode::Car, true)])->toBe([65, 88])
        ->and([$minutes(Mode::Angkot, false), $minutes(Mode::Angkot, true)])->toBe([95, 118])
        ->and($minutes(Mode::Bus, false))->toBeNull();

    // Even a fast bus doesn't change the limit, because nobody can count on it.
    $withBus = travelMatrix(
        ['1>3' => ['ride' => rideSteps(0, 15_000, 45 * 60, 0)]],
        ['1>3' => ['bus' => [new EnteredTime(Origin::Manual, 20, null)]]],
    );
    expect($withBus->trip(1, 3, Mode::Bus, peak: false)->minutes())->toBe(20)
        // It is stuck in the same traffic as everyone else.
        ->and($withBus->trip(1, 3, Mode::Bus, peak: true)->minutes())->toBe(43)
        ->and($withBus->gap(1, 3, peak: false)->minutes())->toBe(55);
});

it('prefers a manual value to a measured one, and that to a calculated one', function () {
    $measured = new EnteredTime(Origin::Measured, 21, 26);
    $manual = new EnteredTime(Origin::Manual, 30, 40);
    $found = function (array $values, bool $peak): array {
        $trip = travelMatrix(exampleRoute(), ['1>3' => ['ojol' => $values]])->trip(1, 3, Mode::Ojol, $peak);

        return [$trip->minutes(), $trip->origin];
    };

    expect($found([], false))->toBe([18, Origin::Computed])
        ->and($found([], true))->toBe([20, Origin::Computed])
        ->and($found([$measured], false))->toBe([21, Origin::Measured])
        ->and($found([$measured], true))->toBe([26, Origin::Measured])
        ->and($found([$manual, $measured], false))->toBe([30, Origin::Manual])
        ->and($found([$manual, $measured], true))->toBe([40, Origin::Manual]);
});

it('adds the calculated extra time when nobody knows the peak hours', function (Origin $origin) {
    $matrix = travelMatrix(exampleRoute(), ['1>3' => ['ojol' => [new EnteredTime($origin, 21, null)]]]);

    $trip = $matrix->trip(1, 3, Mode::Ojol, peak: true);
    expect($trip->minutes())->toBe(23)
        ->and($trip->origin)->toBe($origin)
        // Apart, because nobody measured this one.
        ->and(partsOf($trip))->toBe(['trip 21', 'peak 2'])
        ->and(partsOf($matrix->trip(1, 3, Mode::Ojol, peak: false)))->toBe(['trip 21']);
})->with([Origin::Measured, Origin::Manual]);

it('adds nothing in peak hours to a walk, or where people have entered them', function () {
    $matrix = travelMatrix(exampleRoute(), ['1>3' => [
        'walk' => [new EnteredTime(Origin::Measured, 24, null)],
        'ojol' => [new EnteredTime(Origin::Measured, 21, 26)],
    ]]);

    expect(partsOf($matrix->trip(1, 3, Mode::Walk, peak: true)))->toBe(['trip 24'])
        ->and(partsOf($matrix->trip(1, 3, Mode::Ojol, peak: true)))->toBe(['trip 26']);
});

it('is never slower outside peak hours than in them when someone only knows those', function (int $peakMinutes, int $minutes, Origin $origin) {
    $matrix = travelMatrix(exampleRoute(), ['1>3' => ['ojol' => [new EnteredTime(Origin::Measured, null, $peakMinutes)]]]);

    $trip = $matrix->trip(1, 3, Mode::Ojol, peak: false);
    expect([$trip->minutes(), $trip->origin])->toBe([$minutes, $origin])
        ->and($matrix->trip(1, 3, Mode::Ojol, peak: true)->minutes())->toBe($peakMinutes);
})->with([
    'slower than calculated' => [30, 18, Origin::Computed],
    'faster than calculated' => [15, 15, Origin::Measured],
]);

it('uses a walk for both ways until the other way has its own', function () {
    $ours = new EnteredTime(Origin::Measured, 7, null);
    $theirs = new EnteredTime(Origin::Manual, 9, null);
    $routes = ['1>2' => ['walk' => [walkSteps(400)]], '2>1' => ['walk' => [walkSteps(400)]]];

    $trip = travelMatrix($routes, ['2>1' => ['walk' => [$theirs]]])->trip(1, 2, Mode::Walk, peak: false);
    expect([$trip->minutes(), $trip->origin, $trip->otherWay])->toBe([9, Origin::Manual, true]);

    $trip = travelMatrix($routes, ['2>1' => ['walk' => [$theirs]], '1>2' => ['walk' => [$ours]]])->trip(1, 2, Mode::Walk, peak: false);
    expect([$trip->minutes(), $trip->origin, $trip->otherWay])->toBe([7, Origin::Measured, false]);

    // Rides can differ, because of one-way streets.
    expect(travelMatrix(exampleRoute(), ['3>1' => ['ojol' => [$ours]]])->trip(1, 3, Mode::Ojol, peak: false)->minutes())->toBe(18);
});

it('needs a few minutes between two rooms of a zone', function () {
    $gap = travelMatrix()->gap(1, 1, peak: true);

    expect($gap->minutes())->toBe(5)
        ->and($gap->buffer)->toBe(2)
        ->and($gap->trip->parts[0]->kind)->toBe(PartKind::Within)
        ->and(travelMatrix()->trip(1, 1, Mode::Ojol, peak: true))->toBeNull();
});

it('has a smaller buffer inside a campus', function () {
    expect(travelMatrix(['1>2' => ['walk' => [walkSteps(400)]]])->gap(1, 2, peak: false)->minutes())->toBe(6 + 2);
});

it('never makes up a value for a pair that it does not know', function () {
    $matrix = travelMatrix(exampleRoute(), ['3>2' => ['car' => [new EnteredTime(Origin::Manual, 20, null)]]]);

    expect($matrix->gap(1, 2, peak: false))->toBeNull()
        ->and($matrix->gap(1, 4, peak: false))->toBeNull()
        ->and($matrix->gap(1, 99, peak: false))->toBeNull()
        // A car doesn't set the limit, and nobody travels to Sukabumi between two classes.
        ->and($matrix->missing())->toBe([[1, 2], [2, 1], [2, 3], [3, 1], [3, 2]]);
});

it('follows the settings', function () {
    $matrix = travelMatrix(exampleRoute(), settings: [
        'walk_kmh' => 5, 'pickup_minutes' => 8, 'peak_minutes_per_km' => 4, 'buffer_between' => 10, 'same_zone_minutes' => 6, 'buffer_within' => 0,
    ]);

    // 2.4 + 8 + 4.6 + 4 minutes, and in peak hours 6 more. Then the walk of 22 minutes is faster.
    expect($matrix->gap(1, 3, peak: false)->minutes())->toBe(19 + 10)
        ->and($matrix->trip(1, 3, Mode::Ojol, peak: true)->minutes())->toBe(19 + 6)
        ->and($matrix->gap(1, 3, peak: true)->minutes())->toBe(22 + 10)
        ->and($matrix->gap(1, 1, peak: false)->minutes())->toBe(6);
});

it('takes the middle of several runs', function () {
    expect(EnteredTime::measured([12, 30, 14], []))->toEqual(new EnteredTime(Origin::Measured, 14, null))
        ->and(EnteredTime::measured([12, 15, 40, 9], [20]))->toEqual(new EnteredTime(Origin::Measured, 14, 20))
        ->and(EnteredTime::measured([], [21, 22]))->toEqual(new EnteredTime(Origin::Measured, null, 22));
});
