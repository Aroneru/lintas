<?php

use App\Support\Clock;

it('counts the minutes since midnight, and back', function (string $time, int $minutes) {
    expect(Clock::minutes($time))->toBe($minutes)
        ->and(Clock::time($minutes))->toBe($time);
})->with([
    ['00:00', 0],
    ['07:05', 425],
    ['15:50', 950],
    ['24:00', 1440],
]);

it('reads times as people write them', function (string $text, ?int $minutes) {
    expect(Clock::read($text))->toBe($minutes);
})->with([
    ['08:00', 480],
    ['08.00', 480],
    ['8:05', 485],
    ['13.50', 830],
    ['00:00', 0],
    ['24:00', 1440],
    // As Excel writes a time in a CSV file.
    ['08:30:00', 510],
    ['08.30.00', 510],
    // Excel took the point for a decimal one and dropped the last zero.
    ['8', 480],
    ['8.3', 510],
    ['8.0', 480],
    ['13.5', 830],
    // Nobody knows if this is 08:03 or 08:30.
    ['8:3', null],
    ['8.60', null],
    ['24:01', null],
    ['25:00', null],
    ['0.354166666666667', null],
    ['pagi', null],
    ['', null],
]);
