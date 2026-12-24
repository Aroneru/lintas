<?php

use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Models\ScheduleRules;

it('starts with the hours and breaks that are known so far', function () {
    $rules = ScheduleRules::current();

    expect($rules->days)->toBe([1, 2, 3, 4, 5, 6])
        ->and([$rules->opens, $rules->closes])->toBe(['07:00', '18:00'])
        ->and($rules->longest_walk)->toBe(20)
        ->and(array_column($rules->breaks, 'from', 'name'))->toBe(['Istirahat siang' => '12:00', 'Salat Jumat' => '11:30'])
        ->and(array_column($rules->breaks, 'until'))->toBe(['13:00', '13:00'])
        ->and(array_column($rules->breaks, 'days'))->toBe([[1, 2, 3, 4, 6], [5]])
        ->and(array_column($rules->breaks, 'active'))->toBe([true, true]);
});

it('knows how long a class of some SKS is', function (ClassKind $kind, int $minutes) {
    expect(ScheduleRules::current()->minutes($kind, units: 2))->toBe($minutes);
})->with([
    [ClassKind::Lecture, 100],
    [ClassKind::Practical, 200],
    [ClassKind::Recitation, 100],
]);
