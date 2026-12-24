<?php

use App\Travel\Enums\Mode;
use App\Travel\Models\TravelSettings;
use App\Travel\PeakHours;
use Illuminate\Support\Carbon;

function minuteOf(string $time): int
{
    [$hours, $minutes] = explode(':', $time);

    return (int) $hours * 60 + (int) $minutes;
}

it('starts with the hours of the research', function (string $time, bool $isPeak) {
    expect(TravelSettings::current()->peakHours()->includes(1, minuteOf($time)))->toBe($isPeak);
})->with([
    ['06:29', false], ['06:30', true], ['06:31', true],
    ['08:29', true], ['08:30', false], ['08:31', false],
    ['15:29', false], ['15:30', true], ['18:29', true], ['18:30', false],
]);

it('only has peak hours on its days', function (int $weekday, bool $isPeak) {
    expect(TravelSettings::current()->peakHours()->includes($weekday, minuteOf('07:00')))->toBe($isPeak);
})->with([[1, true], [5, true], [6, false], [7, false]]);

it('knows whether traffic slowed a trip down', function () {
    $peakHours = new PeakHours([5], [['from' => '15:30', 'until' => '18:30']]);

    // A Friday, and the Saturday after it.
    expect($peakHours->slow(Mode::Ojol, Carbon::parse('2026-12-18 15:50')))->toBeTrue()
        ->and($peakHours->slow(Mode::Ojol, Carbon::parse('2026-12-18 18:30')))->toBeFalse()
        ->and($peakHours->slow(Mode::Ojol, Carbon::parse('2026-12-19 15:50')))->toBeFalse()
        ->and($peakHours->slow(Mode::Walk, Carbon::parse('2026-12-18 15:50')))->toBeFalse();
});

it('can do without peak hours', function () {
    expect((new PeakHours([1, 2, 3], []))->includes(1, 480))->toBeFalse()
        ->and((new PeakHours([], [['from' => '00:00', 'until' => '23:59']]))->includes(1, 480))->toBeFalse();
});
