<?php

use App\Academic\Calendar;
use App\Academic\Models\Term;
use App\Validation\Weeks;
use Spatie\Activitylog\Models\Activity;

it('loads the odd semester 2026/2027 with its holidays', function () {
    $this->artisan('lintas:seed')->assertSuccessful()->expectsOutputToContain('Added 1 semester');

    $term = Term::with('holidays')->sole();
    $calendar = Calendar::for($term);

    expect($term->name)->toBe('Gasal 2026/2027')
        ->and($term->holidays)->toHaveCount(2)
        ->and(Activity::count())->toBe(0);

    // What the calendar of IPB promises: 14 classes for every weekday.
    foreach (range(1, 6) as $weekday) {
        foreach (Weeks::list(Weeks::ALL) as $week) {
            expect($calendar->date($week, $weekday))->not->toBeNull();
        }
    }
});

it('leaves a semester alone that is already there', function () {
    $this->artisan('lintas:seed')->assertSuccessful();
    $term = Term::sole();
    $term->update(['finals_until' => '2026-12-23']);
    $term->holidays()->delete();

    $this->artisan('lintas:seed')->assertSuccessful()->expectsOutputToContain('Added 0 semesters');

    expect(Term::sole()->finals_until->toDateString())->toBe('2026-12-23')
        ->and($term->holidays()->count())->toBe(0);
});
