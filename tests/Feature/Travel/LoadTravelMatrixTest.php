<?php

use App\Gis\Import\LoadPlaces;
use App\Gis\Models\Zone;
use App\Travel\Import\RouteFiles;
use App\Travel\LoadTravelMatrix;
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
