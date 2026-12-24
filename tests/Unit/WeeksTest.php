<?php

use App\Scheduling\WeekText;
use App\Validation\Weeks;

it('knows the 14 weeks with classes, without those of UTS and UAS', function () {
    expect(Weeks::list(Weeks::ALL))->toBe([1, 2, 3, 4, 5, 6, 7, 9, 10, 11, 12, 13, 14, 15])
        ->and(Weeks::of([1, 2, 3, 4, 5, 6, 7, 9, 10, 11, 12, 13, 14, 15]))->toBe(Weeks::ALL)
        ->and(Weeks::list(Weeks::of([9, 1, 9])))->toBe([1, 9])
        ->and(Weeks::list(0))->toBe([]);
});

it('reads weeks as people write them', function (string $text, array $weeks) {
    expect(Weeks::list(WeekText::read($text)))->toBe($weeks);
})->with([
    ['1-7', [1, 2, 3, 4, 5, 6, 7]],
    ['1–3, 9', [1, 2, 3, 9]],
    [' 9 - 11 ;1', [1, 9, 10, 11]],
    ['1,3,5', [1, 3, 5]],
    ['Ganjil', [1, 3, 5, 7, 9, 11, 13, 15]],
    ['genap', [2, 4, 6, 10, 12, 14]],
]);

it('does not guess what other text means', function (string $text) {
    expect(WeekText::read($text))->toBeNull();
})->with([
    'nothing' => [''],
    'UTS' => ['8'],
    'a range over UTS' => ['1-14'],
    'UAS' => ['15-16'],
    'zero' => ['0'],
    'the wrong way around' => ['7-1'],
    'words' => ['tiap minggu'],
    'half a range' => ['1-'],
    'a date from Excel' => ['2026-07-01'],
]);

it('writes weeks as short as possible', function (array $weeks, string $text) {
    expect(WeekText::write(Weeks::of($weeks)))->toBe($text);
})->with([
    [[1, 2, 3, 4, 5, 6, 7], '1–7'],
    [[1, 3, 4, 9, 10, 11], '1, 3, 4, 9–11'],
    [[7, 9], '7, 9'],
    [[15], '15'],
    [[], ''],
]);
