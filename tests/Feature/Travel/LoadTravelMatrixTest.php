<?php

use App\Gis\Import\LoadPlaces;
use App\Gis\Models\Zone;
use App\Travel\Enums\Mode;
use App\Travel\Enums\Origin;
use App\Travel\Import\RouteFiles;
use App\Travel\LoadTravelMatrix;
use App\Travel\Models\TravelOverride;
use App\Travel\Models\TravelRun;
use App\Travel\Models\TravelSettings;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    app(LoadPlaces::class)->handle(base_path('data/seed'));
    app(RouteFiles::class)->load(base_path('data/seed'));
    $this->zone = fn (string $campus, string $code = 'KAMPUS'): int => Zone::whereRelation('campus', 'code', $campus)->firstWhere('code', $code)->id;
});

it('knows how long people need between any two zones in Bogor', function () {
    $matrix = app(LoadTravelMatrix::class)->handle();

    $cilibende = ($this->zone)('cilibende');
    $baranangsiang = ($this->zone)('baranangsiang');
    $fem = ($this->zone)('dramaga', 'FEM');

    expect($matrix->missing())->toBe([])
        ->and($matrix->gap($cilibende, $baranangsiang, peak: false)->minutes())->toBeBetween(15, 25)
        ->and($matrix->gap($fem, $cilibende, peak: false)->minutes())->toBeBetween(50, 75)
        ->and($matrix->gap($fem, $cilibende, peak: true)->minutes())->toBeBetween(70, 95)
        ->and($matrix->gap($fem, ($this->zone)('sukabumi'), peak: false))->toBeNull();
});

it('lists a zone without routes as missing in both directions', function () {
    $campus = Zone::find(($this->zone)('dramaga', 'FEM'))->campus;
    $new = Zone::factory()->for($campus)->create();

    $missing = app(LoadTravelMatrix::class)->handle()->missing();

    expect($missing)->toHaveCount(2 * 20)
        ->and(array_filter($missing, fn (array $pair): bool => ! in_array($new->id, $pair, true)))->toBe([]);
});

it('uses what people entered before what it calculated', function () {
    $way = ['from_zone_id' => ($this->zone)('cilibende'), 'to_zone_id' => ($this->zone)('baranangsiang')];
    $minutes = function (bool $peak) use ($way): array {
        $trip = app(LoadTravelMatrix::class)->handle()->trip($way['from_zone_id'], $way['to_zone_id'], Mode::Ojol, $peak);

        return [$trip->origin, $trip->minutes()];
    };
    expect($minutes(false))->toBe([Origin::Computed, 14]);

    // On a Thursday. Seven o'clock is a peak hour.
    foreach (['10:00' => 17, '11:30' => 25, '13:15' => 16, '07:00' => 31] as $time => $took) {
        TravelRun::factory()->create([...$way, 'started_at' => "2026-12-17 {$time}", 'minutes' => $took]);
    }
    expect($minutes(false))->toBe([Origin::Measured, 17])
        ->and($minutes(true))->toBe([Origin::Measured, 31]);

    TravelOverride::factory()->create([...$way, 'minutes' => 18, 'peak_minutes' => 40]);
    expect($minutes(false))->toBe([Origin::Manual, 18])
        ->and($minutes(true))->toBe([Origin::Manual, 40]);
});

it('counts a walk in peak hours like any other walk', function () {
    $way = ['from_zone_id' => ($this->zone)('cilibende'), 'to_zone_id' => ($this->zone)('gunung-gede')];
    TravelRun::factory()->create([...$way, 'mode' => Mode::Walk, 'started_at' => '2026-12-17 07:00', 'minutes' => 20]);

    foreach ([false, true] as $peak) {
        $trip = app(LoadTravelMatrix::class)->handle()->trip($way['from_zone_id'], $way['to_zone_id'], Mode::Walk, $peak);
        expect([$trip->origin, $trip->minutes()])->toBe([Origin::Measured, 20]);
    }
});

it('asks the database the same few questions, however many zones there are', function () {
    DB::enableQueryLog();
    app(LoadTravelMatrix::class)->handle();

    expect(count(DB::getQueryLog()))->toBeLessThanOrEqual(5);
});

it('uses the settings that people changed', function () {
    TravelSettings::current()->update(['buffer_between' => 15]);
    $gap = app(LoadTravelMatrix::class)->handle()->gap(($this->zone)('cilibende'), ($this->zone)('gunung-gede'), peak: false);

    expect($gap->buffer)->toBe(15);
});
