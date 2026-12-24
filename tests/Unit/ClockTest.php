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
