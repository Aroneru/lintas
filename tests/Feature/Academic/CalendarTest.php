<?php

use App\Academic\Calendar;
use App\Academic\Models\Term;
use App\Validation\Weeks;

/**
 * The odd semester 2026/2027, as IPB published it.
 *
 * @param  array<string, string>  $dates
 * @param  list<array{date: string, name?: string, replaced_on?: string|null}>|null  $holidays
 */
function oddSemester(array $dates = [], ?array $holidays = null): Term
{
    $term = Term::factory()->create([
        'starts_on' => '2026-08-18',
        'midterm_from' => '2026-10-07',
        'midterm_until' => '2026-10-20',
        'finals_from' => '2026-12-09',
        'finals_until' => '2026-12-22',
        ...$dates,
    ]);

    $term->holidays()->createMany(array_map(fn (array $holiday): array => ['name' => 'Libur', ...$holiday], $holidays ?? [
        ['date' => '2026-08-17', 'replaced_on' => '2026-10-05'],
        ['date' => '2026-08-25', 'replaced_on' => '2026-10-06'],
    ]));

    return $term;
}

/** @return list<string|null> The dates of a weekday, by week */
function datesOf(Calendar $calendar, int $weekday): array
{
    return array_map(fn (int $week): ?string => $calendar->date($week, $weekday)?->toDateString(), Weeks::list(Weeks::ALL));
}

it('gives every weekday 7 classes before UTS and 7 after it', function (int $weekday) {
    $dates = datesOf(Calendar::for(oddSemester()), $weekday);

    expect($dates)->toHaveCount(14)->not->toContain(null)
        ->and(array_slice($dates, 0, 7))->each->toBeLessThan('2026-10-07')
        ->and(array_slice($dates, 7))->each->toBeGreaterThan('2026-10-20')
        ->and(array_slice($dates, 7))->each->toBeLessThan('2026-12-09');
})->with([1, 2, 3, 4, 5, 6]);

it('leaves out holidays and counts the days that make up for them', function () {
    $calendar = Calendar::for(oddSemester());

    expect($calendar->date(1, 1)->toDateString())->toBe('2026-08-24')
        ->and($calendar->date(7, 1)->toDateString())->toBe('2026-10-05')
        ->and($calendar->date(1, 2)->toDateString())->toBe('2026-08-18')
        ->and($calendar->date(2, 2)->toDateString())->toBe('2026-09-01')
        ->and($calendar->date(9, 3)->toDateString())->toBe('2026-10-21')
        ->and($calendar->date(9, 1)->toDateString())->toBe('2026-10-26');
});

it('lets the classes of a holiday meet on another weekday', function () {
    // Wednesday 11 November is made up on Saturday 14 November.
    $calendar = Calendar::for(oddSemester(holidays: [['date' => '2026-11-11', 'replaced_on' => '2026-11-14']]));

    expect($calendar->date(12, 3)->toDateString())->toBe('2026-11-14')
        ->and($calendar->date(13, 3)->toDateString())->toBe('2026-11-18')
        ->and(datesOf($calendar, 6))->not->toContain('2026-11-14')
        ->and($calendar->classesOn(new DateTimeImmutable('2026-11-14')))->toBe(['week' => 12, 'weekday' => 3])
        ->and($calendar->classesOn(new DateTimeImmutable('2026-11-11')))->toBeNull();
});

it('says which classes meet on a date', function (string $date, ?array $classes) {
    expect(Calendar::for(oddSemester())->classesOn(new DateTimeImmutable($date)))->toBe($classes);
})->with([
    'the first day' => ['2026-08-18', ['week' => 1, 'weekday' => 2]],
    'a day with a time' => ['2026-09-02 13:30', ['week' => 3, 'weekday' => 3]],
    'a holiday' => ['2026-08-25', null],
    'a Sunday' => ['2026-08-23', ['week' => 1, 'weekday' => 7]],
    'before the semester' => ['2026-08-17', null],
    'the last day before UTS' => ['2026-10-06', ['week' => 7, 'weekday' => 2]],
    'UTS' => ['2026-10-07', null],
    'the last day of UTS' => ['2026-10-20', null],
    'week 9' => ['2026-10-21', ['week' => 9, 'weekday' => 3]],
    'UAS' => ['2026-12-09', null],
    'after the semester' => ['2027-01-04', null],
]);

it('has no date for a week that fell out', function () {
    $calendar = Calendar::for(oddSemester(holidays: [['date' => '2026-09-01', 'replaced_on' => null]]));

    expect(datesOf($calendar, 2))->toHaveCount(14)
        ->and($calendar->date(7, 2)->toDateString())->toBe('2026-10-06');

    $calendar = Calendar::for(oddSemester(holidays: [
        ['date' => '2026-09-01', 'replaced_on' => null],
        ['date' => '2026-09-08', 'replaced_on' => null],
    ]));

    expect($calendar->date(6, 2)->toDateString())->toBe('2026-10-06')
        ->and($calendar->date(7, 2))->toBeNull();
});
