<?php

use App\Validation\Facts;
use App\Validation\Level;
use App\Validation\Rule;
use App\Validation\Session;
use App\Validation\Validator;
use App\Validation\Violation;
use App\Validation\Weeks;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\Unit\Validation\Golden;
use Tests\Unit\Validation\SlowValidator;

$check = function (array $case) {
    $found = new Validator(Golden::facts($case['facts'] ?? []))
        ->violations(array_map(Golden::session(...), $case['classes']));

    expect(array_map(Golden::found(...), $found))->toBe(array_map(Golden::expected(...), $case['violations']));
};

it('follows the rules about rooms', $check)->with(Golden::cases('rooms'));
it('follows the rules about lecturers and groups', $check)->with(Golden::cases('people'));
it('follows the rules about hours', $check)->with(Golden::cases('hours'));
it('follows the rules about travel', $check)->with(Golden::cases('travel'));

it('says how many minutes are missing', function () {
    $classes = [
        Golden::session(['id' => 1, 'start' => '15:00', 'minutes' => 50, 'groups' => [1]]),
        Golden::session(['id' => 2, 'start' => '16:00', 'room' => 201, 'groups' => [1]]),
        Golden::session(['id' => 3, 'day' => 2, 'room' => 201, 'groups' => [1]]),
        Golden::session(['id' => 4, 'day' => 2, 'start' => '14:00', 'room' => 301, 'groups' => [1]]),
    ];

    [$tooShort, $unknown] = new Validator(Golden::facts())->violations($classes);

    // 16 minutes and a buffer of 5, with 10 minutes between the classes.
    expect($tooShort->rule)->toBe(Rule::TravelTooShort)
        ->and($tooShort->level())->toBe(Level::Broken)
        ->and($tooShort->shortfall())->toBe(11)
        ->and($unknown->rule)->toBe(Rule::TravelUnknown)
        ->and($unknown->shortfall())->toBeNull();
});

it('gives the same result for every order of the classes, groups and lecturers', function () {
    $random = new Randomizer(new Mt19937(7));
    $classes = randomClasses($random, 14);
    $validator = new Validator(Golden::facts());
    $found = $validator->violations($classes);
    expect($found)->not->toBeEmpty();

    $mixed = array_map(fn (Session $class): Session => new Session(...[
        ...get_object_vars($class),
        'groups' => array_reverse($class->groups),
        'lecturers' => array_reverse($class->lecturers, true),
    ]), $random->shuffleArray($classes));

    expect(array_map(Golden::found(...), $validator->violations($mixed)))->toBe(array_map(Golden::found(...), $found));
});

it('finds the same as a slow validator that looks at every week, person and minute', function (int $seed) {
    $facts = Golden::facts(['longest_walk' => 15]);
    $rules = [];

    for ($schedule = 0; $schedule < 50; $schedule++) {
        $classes = randomClasses(new Randomizer(new Mt19937($seed * 100 + $schedule)), 3 + $schedule % 7);
        $found = pairsOf($facts, $classes);

        expect(array_map(sentence(...), $found))->toEqualCanonicalizing(new SlowValidator($facts)->violations($classes));
        array_push($rules, ...array_map(fn (Violation $violation): string => $violation->rule->value, $found));
    }

    // Otherwise these schedules would prove nothing.
    expect(array_unique($rules))->toContain(
        'ROOM_OVERLAP', 'LECTURER_OVERLAP', 'GROUP_OVERLAP', 'TRAVEL_TOO_SHORT', 'REGION_SAME_DAY', 'LONG_WALK', 'TRAVEL_UNKNOWN',
    );
})->with(range(1, 6));

it('checks 2,000 classes in much less than 5 seconds', function () {
    $random = new Randomizer(new Mt19937(1));
    [$students, $lecturers, $rooms] = [240, 300, 200];

    // Classes of students with two halves each, and rooms in all zones.
    $groups = $places = [];
    for ($id = 1; $id <= $students; $id++) {
        $groups += [$id => null, 1000 + $id => $id, 2000 + $id => $id];
    }
    for ($id = 1; $id <= $rooms; $id++) {
        $places[$id] = ['campus' => 3, 'zone' => 30 + $id % 3, 'seats' => 50, 'type' => 'classroom', 'facilities' => []];
    }

    $classes = [];
    for ($id = 1; $id <= 2000; $id++) {
        $classes[] = new Session(
            id: $id,
            day: $random->getInt(1, 6),
            start: 420 + 10 * $random->getInt(0, 54),
            minutes: 100,
            weeks: $id % 10 === 0 ? Weeks::of([1, 2, 3]) : Weeks::ALL,
            room: $random->getInt(1, $rooms),
            groups: [$random->getInt(1, $students) + 1000 * $random->getInt(0, 2)],
            lecturers: [$random->getInt(1, $lecturers) => Weeks::ALL],
        );
    }
    $validator = new Validator(Golden::facts(['groups' => $groups, 'rooms' => $places, 'lecturers' => array_fill(1, $lecturers, [])]));

    $start = hrtime(true);
    $violations = $validator->violations($classes);

    expect((hrtime(true) - $start) / 1e9)->toBeLessThan(2.5)
        ->and(count($violations))->toBeGreaterThan(500);
});

/**
 * Classes that are likely to be in each other's way.
 *
 * @return list<Session>
 */
function randomClasses(Randomizer $random, int $count): array
{
    $pick = fn (array $values): mixed => $values[$random->getInt(0, count($values) - 1)];
    $weeks = [Weeks::ALL, Weeks::ALL, Weeks::of([1, 2, 3]), Weeks::of([3, 9]), Weeks::of([9, 10, 11, 12, 13, 14, 15])];
    $rooms = [101, 101, 102, 109, 201, 301, 311, 321, 401];

    $classes = [];
    for ($id = 1; $id <= $count; $id++) {
        // Seven of ten are in a room. The others are online, in the field or not planned yet.
        $kind = $random->getInt(1, 10);
        $lecturers = $random->pickArrayKeys([1 => 0, 2 => 0, 3 => 0], $random->getInt(1, 2));

        $classes[] = new Session(
            id: $id,
            day: $random->getInt(1, 2),
            start: 420 + 10 * $random->getInt(0, 54),
            minutes: $pick([30, 50, 50, 100, 200]),
            weeks: $pick($weeks),
            room: $kind <= 7 ? $pick($rooms) : null,
            zone: $kind === 8 ? $pick([10, 20, 30, 31, 40]) : null,
            online: $kind === 9,
            groups: $random->pickArrayKeys([1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0], $random->getInt(1, 2)),
            lecturers: array_combine($lecturers, array_map(fn (): int => $pick($weeks), $lecturers)),
        );
    }

    return $classes;
}

/**
 * The violations that the slow validator looks for as well.
 *
 * @param  list<Session>  $classes
 * @return list<Violation>
 */
function pairsOf(Facts $facts, array $classes): array
{
    return array_values(array_filter(
        new Validator($facts)->violations($classes),
        fn (Violation $violation): bool => $violation->second !== null,
    ));
}

/** In the words of the slow validator. */
function sentence(Violation $violation): string
{
    $period = $violation->period === null ? 'all day' : implode('-', $violation->period);
    $needs = $violation->trip === null ? '' : " needs {$violation->trip}+{$violation->buffer}".($violation->peak ? ' peak' : '');
    $who = match ($violation->rule) {
        Rule::RoomOverlap => ['room'],
        default => [
            ...array_map(fn (int $group): string => "group {$group}", $violation->groups),
            ...array_map(fn (int $lecturer): string => "lecturer {$lecturer}", $violation->lecturers),
        ],
    };

    return "{$violation->rule->value} {$violation->first->id}-{$violation->second?->id} {$period}{$needs} for "
        .implode(', ', $who).' in '.implode(',', Weeks::list($violation->weeks));
}
