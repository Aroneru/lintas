<?php

use App\Academic\Enums\RoomStatus;
use App\Academic\Models\Course;
use App\Academic\Models\Facility;
use App\Academic\Models\Lecturer;
use App\Academic\Models\Room;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Models\User;
use App\Scheduling\Actions\StartAudit;
use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Jobs\AuditSchedule;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\AuditViolation;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Scheduling\Models\ScheduleRules;
use App\Scheduling\RunAudit;
use App\Travel\Models\TravelOverride;
use App\Travel\Models\TravelSettings;
use App\Validation\Level;
use App\Validation\Rule;
use App\Validation\Weeks;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    $this->world = new World;
});

/** Checks the schedule now, and gives the problems. */
function audited(?Schedule $schedule = null): Collection
{
    return app(StartAudit::class)->handle($schedule ?? test()->world->schedule)->violations;
}

/** @return list<string> */
function brokenRules(): array
{
    return audited()->map(fn (AuditViolation $violation): string => $violation->rule->value)->all();
}

it('explains the example of the specification, with its minutes and the parts of the trip', function () {
    $group = $this->world->group('TPL A');
    [$first, $second] = $this->world->example($group);
    $person = User::factory()->create();

    $audit = app(StartAudit::class)->handle($this->world->schedule, $person);
    $violation = $audit->violations->sole();

    expect($audit->refresh()->status)->toBe(AuditStatus::Done)
        ->and($audit->progress)->toBe(100)
        ->and($audit->started_by)->toBe($person->id)
        ->and($audit->finished_at)->not->toBeNull()
        ->and($audit->summary)->toEqual([
            'classes' => 2,
            'problems' => 1,
            'levels' => ['broken' => 1, 'tight' => 0, 'unknown' => 0],
            'rules' => ['TRAVEL_TOO_SHORT' => 1],
            'unchecked' => ['time' => 0, 'room' => 0, 'size' => 1, 'groups' => 0, 'lecturers' => 2],
        ])
        ->and($violation->only(['rule', 'level', 'first_class_id', 'second_class_id', 'from_zone_id', 'to_zone_id', 'weeks', 'gap', 'trip', 'buffer', 'shortfall']))->toEqual([
            'rule' => Rule::TravelTooShort,
            'level' => Level::Broken,
            'first_class_id' => $first->id,
            'second_class_id' => $second->id,
            'from_zone_id' => $this->world->cilibende->id,
            'to_zone_id' => $this->world->baranangsiang->id,
            'weeks' => Weeks::ALL,
            'gap' => 10,
            'trip' => 20,
            'buffer' => 5,
            'shortfall' => 15,
        ])
        ->and($violation->details)->toEqual([
            'first' => [
                'code' => 'MK101', 'course' => 'Basis Data', 'kind' => 'recitation', 'groups' => [['TPL A', 3]], 'size' => 38,
                'day' => 1, 'start' => 900, 'minutes' => 50, 'online' => false, 'room' => 'CLB 1.01', 'place' => 'Cilibende',
            ],
            'second' => [
                'code' => 'MK102', 'course' => 'Statistika', 'kind' => 'lecture', 'groups' => [['TPL A', 3]], 'size' => null,
                'day' => 1, 'start' => 960, 'minutes' => 100, 'online' => false, 'room' => 'BRN 2.02', 'place' => 'Baranangsiang',
            ],
            'groups' => [['TPL A', 3]],
            'lecturers' => [],
            'period' => [950, 960],
            'peak' => true,
            'trip' => [
                'mode' => 'ojol',
                'origin' => 'computed',
                'minutes' => 20,
                'other_way' => false,
                'parts' => [
                    ['kind' => 'walk', 'minutes' => 3, 'to' => 'Gerbang'],
                    ['kind' => 'pickup', 'minutes' => 5, 'to' => null],
                    ['kind' => 'ride', 'minutes' => 7, 'to' => 'Pintu 2'],
                    ['kind' => 'walk', 'minutes' => 5, 'to' => null],
                ],
            ],
        ]);
});

it('says what a rule needs besides the two classes', function (Closure $class, string $rule, array $details) {
    $class($this->world);

    $violation = audited()->sole();
    expect($violation->rule->value)->toBe($rule)
        ->and($violation->details)->toMatchArray($details);
})->with([
    'seats' => [
        fn (World $world) => $world->class(['size' => 41]),
        'ROOM_TOO_SMALL', ['seats' => 40],
    ],
    'types of rooms' => [
        fn (World $world) => $world->class(['room_types' => ['computer_lab', 'laboratory']]),
        'ROOM_WRONG_TYPE', ['room_type' => 'classroom', 'needs' => ['computer_lab', 'laboratory']],
    ],
    'only the things that are missing' => [
        function (World $world) {
            $things = array_map(fn (string $name): Facility => Facility::create(['name' => $name]), ['Proyektor', 'Mikroskop', 'Komputer']);
            $world->here->facilities()->attach($things[0]);
            $world->class()->facilities()->attach(array_column($things, 'id'));
        },
        'ROOM_LACKS_FACILITY', ['needs' => ['Komputer', 'Mikroskop']],
    ],
    'why a room is closed' => [
        function (World $world) {
            $world->here->update(['status' => RoomStatus::Renovation]);
            $world->class();
        },
        'ROOM_BLOCKED', ['closed' => 'renovation', 'period' => null],
    ],
    'the name of a break' => [
        fn (World $world) => $world->class(['day' => 5, 'start' => '10:30']),
        'BREAK_TIME', ['break' => 'Salat Jumat', 'period' => [690, 780]],
    ],
    'the hours' => [
        fn (World $world) => $world->class(['start' => '17:00']),
        'OUTSIDE_HOURS', ['period' => [420, 1080]],
    ],
    'the longest walk' => [
        function (World $world) {
            ScheduleRules::current()->update(['longest_walk' => 2]);
            $group = $world->group();
            $world->class(['start' => '08:00'], [$group]);
            $world->class(['start' => '13:00', 'room_id' => $world->room($world->cilibende, 'CLB 1.02')->id], [$group]);
        },
        'LONG_WALK', ['longest_walk' => 2],
    ],
]);

it('knows the weeks in which a room is blocked by date', function () {
    // The second Monday and the third Tuesday of the semester.
    $this->world->here->blocks()->create(['starts_at' => '2026-08-31 10:00', 'ends_at' => '2026-09-01 12:00', 'reason' => 'Perbaikan']);
    $this->world->class(['day' => 1, 'start' => '08:20']);
    $this->world->class(['day' => 1, 'start' => '13:00']);
    $this->world->class(['day' => 2, 'start' => '08:00']);
    $this->world->class(['day' => 2, 'start' => '13:00']);
    $this->world->class(['day' => 3, 'start' => '08:00']);

    $violations = audited();

    expect($violations->map(fn (AuditViolation $violation): array => [
        $violation->rule->value, $violation->details['first']['day'], Weeks::list($violation->weeks), $violation->details['period'],
    ])->all())->toBe([
        ['ROOM_BLOCKED', 1, [2], [600, 1440]],
        ['ROOM_BLOCKED', 2, [3], [0, 720]],
    ])
        // Reasons can be personal.
        ->and($violations->toJson())->not->toContain('Perbaikan');
});

it('says when nobody knows in which zone a building is', function () {
    $this->world->there->building->update(['zone_id' => null]);
    $this->world->example($this->world->group());

    $violation = audited()->sole();
    expect($violation->rule)->toBe(Rule::TravelUnknown)
        ->and($violation->level)->toBe(Level::Unknown)
        ->and($violation->only(['from_zone_id', 'to_zone_id', 'trip', 'shortfall']))->toBe([
            'from_zone_id' => $this->world->cilibende->id, 'to_zone_id' => null, 'trip' => null, 'shortfall' => null,
        ])
        ->and($violation->details['second']['place'])->toBe('Baranangsiang')
        ->and($violation->details['trip'])->toBeNull();
});

it('knows places in the field, online classes and the times of lecturers', function () {
    [$ani, $budi] = Lecturer::factory()->count(2)->create();
    $term = $this->world->schedule->term;
    $ani->times()->create(['term_id' => $term->id, 'day' => 1, 'from' => '08:00', 'until' => '09:00']);
    $budi->times()->create(['term_id' => Term::factory()->create()->id, 'day' => 1, 'from' => '08:00', 'until' => '09:00']);

    $this->world->class(['start' => '08:00', 'delivery' => 'online', 'room_id' => null], lecturers: [$ani, $budi]);
    $this->world->class(['start' => '10:00', 'delivery' => 'field', 'room_id' => null, 'zone_id' => $this->world->cilibende->id], lecturers: [$ani->id => Weeks::of([1, 2])]);
    $this->world->class(['start' => '11:40', 'minutes' => 20, 'room_id' => $this->world->there->id], lecturers: [$ani]);

    expect(audited()->map(fn (AuditViolation $violation): array => [
        $violation->rule->value, $violation->details['lecturers'], Weeks::list($violation->weeks), $violation->details['first']['place'],
    ])->all())->toBe([
        ['LECTURER_UNAVAILABLE', [$ani->id], Weeks::list(Weeks::ALL), null],
        ['TRAVEL_TOO_SHORT', [$ani->id], [1, 2], 'Cilibende'],
    ]);
});

it('checks practical groups, and names the class if both are affected', function () {
    $class = $this->world->group('TPL A');
    $halves = [$this->world->group('TPL A P1', $class), $this->world->group('TPL A P2', $class)];
    $this->world->class(['start' => '08:00'], [$class]);
    $this->world->class(['start' => '08:00', 'room_id' => $this->world->there->id], [$halves[1]]);
    $this->world->class(['day' => 2, 'start' => '08:00'], [$class]);
    $this->world->class(['day' => 2, 'start' => '08:00', 'room_id' => $this->world->there->id], $halves);

    expect(audited()->map(fn (AuditViolation $violation): array => [$violation->rule->value, $violation->details['groups']])->all())->toBe([
        ['GROUP_OVERLAP', [['TPL A P2', 3]]],
        ['GROUP_OVERLAP', [['TPL A', 3]]],
    ]);
});

it('names the groups of a class in the same order as everywhere', function () {
    $this->world->class(['size' => 41], [
        $this->world->group('TPL B', semester: 1), $this->world->group('TPL A', semester: 3), $this->world->group('TPL A', semester: 1),
    ]);

    expect(audited()->sole()->details['first']['groups'])->toBe([['TPL A', 1], ['TPL B', 1], ['TPL A', 3]]);
});

it('counts what it cannot check', function () {
    $lecturer = Lecturer::factory()->create();
    $this->world->class(['day' => null, 'start' => null, 'size' => 20], [$this->world->group()], [$lecturer]);
    $this->world->class(['room_id' => null, 'size' => 20], [$this->world->group('TPL B')], [$lecturer]);
    $this->world->class(['day' => 2]);
    // These don't need a room.
    $this->world->class(['day' => 3, 'room_id' => null, 'delivery' => 'online'], [$this->world->group('TPL C')], [$lecturer]);

    audited();

    expect(Audit::sole()->summary)->toMatchArray([
        'classes' => 4,
        'problems' => 0,
        'unchecked' => ['time' => 1, 'room' => 1, 'size' => 1, 'groups' => 1, 'lecturers' => 1],
    ]);
});

it('only keeps the problems of the latest audit, and the numbers of all', function () {
    [$first] = $this->world->example($this->world->group());
    $other = Schedule::factory()->create();
    ClassSession::factory()->for($other)->create(['day' => 7, 'start_minute' => 600]);

    audited();
    audited($other);
    $first->update(['start_minute' => 780]);
    audited();

    expect(Audit::orderBy('id')->get()->map(fn (Audit $audit): array => [$audit->summary['problems'], $audit->violations()->count()])->all())
        ->toBe([[1, 0], [1, 1], [0, 0]]);
});

it('counts all problems of a kind, but only keeps the first thousand', function () {
    $lecturer = Lecturer::factory()->create();
    ClassSession::factory()->count(50)->for($this->world->schedule)->create(['course_id' => Course::factory()])
        ->each(fn (ClassSession $class) => $class->lecturers()->attach($lecturer));

    expect(audited())->toHaveCount(RunAudit::MOST_OF_A_KIND)
        ->and(Audit::sole()->summary['rules'])->toBe(['LECTURER_OVERLAP' => 1225]);
});

it('checks 2,000 classes in 5 seconds', function () {
    $term = $this->world->schedule->term_id;
    $number = fn (string $table): int => (int) DB::table($table)->min('id');
    $many = fn (string $table, int $count, Closure $row) => DB::table($table)->insert(array_map($row, range(0, $count - 1)));

    $many('courses', 200, fn (int $index): array => ['code' => "MK{$index}", 'name' => "Mata Kuliah {$index}"]);
    $many('student_groups', 240, fn (int $index): array => ['term_id' => $term, 'semester' => 1, 'name' => "K {$index}"]);
    $many('lecturers', 300, fn (int $index): array => ['name' => "Dosen {$index}"]);
    $many('rooms', 200, fn (int $index): array => [
        'building_id' => ($index % 2 === 0 ? $this->world->here : $this->world->there)->building_id,
        'code' => "R {$index}", 'floor' => 1, 'capacity' => 50, 'type' => 'classroom', 'step_free' => 'unknown', 'status' => 'active',
    ]);
    [$course, $group, $lecturer, $room] = array_map($number, ['courses', 'student_groups', 'lecturers', 'rooms']);
    $many('class_sessions', 2000, fn (int $index): array => [
        'schedule_id' => $this->world->schedule->id, 'course_id' => $course + $index % 200, 'kind' => 'lecture', 'minutes' => 100, 'size' => 40,
        'delivery' => 'on_site', 'weeks' => Weeks::ALL, 'day' => 1 + $index % 6, 'start_minute' => 420 + 10 * ($index * 7 % 54), 'room_id' => $room + 2 + $index % 200,
    ]);
    $class = $number('class_sessions');
    $many('class_session_group', 2000, fn (int $index): array => ['class_session_id' => $class + $index, 'student_group_id' => $group + $index % 240]);
    $many('class_session_lecturer', 2000, fn (int $index): array => ['class_session_id' => $class + $index, 'lecturer_id' => $lecturer + $index % 300]);

    $start = hrtime(true);
    audited();
    $seconds = (hrtime(true) - $start) / 1e9;

    expect($seconds)->toBeLessThan(5)
        ->and(Audit::sole()->summary['problems'])->toBeGreaterThan(1000);
});

it('keeps no names of lecturers', function () {
    $lecturer = Lecturer::factory()->create(['code' => 'D-77', 'name' => 'Ani Contoh']);
    $this->world->class(lecturers: [$lecturer]);
    $this->world->class(['room_id' => $this->world->there->id], lecturers: [$lecturer]);

    $violation = audited()->sole();
    expect($violation->details['lecturers'])->toBe([$lecturer->id])
        ->and($violation->toJson().Audit::sole()->toJson())->not->toContain('Ani', 'D-77');
});

describe('a result that is out of date', function () {
    beforeEach(function () {
        $this->group = $this->world->group();
        $this->lecturer = Lecturer::factory()->create();
        [$this->first, $this->second] = $this->world->example($this->group);
        $this->first->lecturers()->attach($this->lecturer);
        audited();
        $this->audit = Audit::sole();
        expect($this->audit->isOutdated())->toBeFalse();
    });

    it('is one after a change that matters', function (Closure $change) {
        $change($this);

        expect($this->audit->isOutdated())->toBeTrue();
    })->with([
        'another time of a class' => [fn (object $test) => $test->first->update(['start_minute' => 600])],
        'another group' => [fn (object $test) => $test->first->groups()->sync([])],
        'other weeks of a lecturer' => [fn (object $test) => $test->first->lecturers()->updateExistingPivot($test->lecturer, ['weeks' => 2])],
        'a class less' => [fn (object $test) => $test->second->delete()],
        'a smaller room' => [fn (object $test) => $test->world->here->update(['capacity' => 30])],
        'a blocked room' => [fn (object $test) => $test->world->here->blocks()->create(['starts_at' => '2026-08-31', 'ends_at' => '2026-09-01', 'reason' => 'Perbaikan'])],
        'a building in another zone' => [fn (object $test) => $test->world->here->building->update(['zone_id' => null])],
        'a time of a lecturer' => [fn (object $test) => $test->lecturer->times()->create(['term_id' => $test->group->term_id, 'day' => 3, 'from' => '08:00', 'until' => '10:00'])],
        'a new practical group' => [fn (object $test) => $test->world->group('TPL A P1', $test->group)],
        'a travel time' => [fn (object $test) => TravelOverride::factory()->create(['from_zone_id' => $test->world->cilibende->id, 'to_zone_id' => $test->world->baranangsiang->id])],
        'a travel setting' => [fn () => TravelSettings::current()->update(['buffer_between' => 10])],
        'the rules' => [fn () => ScheduleRules::current()->update(['closes' => '17:00'])],
    ]);

    it('is not one after a change that this schedule has nothing to do with', function (Closure $change) {
        $change($this);

        expect($this->audit->isOutdated())->toBeFalse();
    })->with([
        'a note about the room' => [fn (object $test) => $test->world->here->update(['note' => 'Kunci di satpam'])],
        'another room' => [fn (object $test) => $test->world->room($test->world->cilibende, 'CLB 9.99')],
        'a group without classes' => [fn (object $test) => $test->world->group('TPL Z')],
        'a class of another schedule' => [fn () => ClassSession::factory()->create()],
        'the name of a lecturer' => [fn (object $test) => $test->lecturer->update(['name' => 'Budi Contoh'])],
    ]);
});

describe('in the queue', function () {
    beforeEach(function () {
        Queue::fake();
        $this->start = fn (): Audit => app(StartAudit::class)->handle($this->world->schedule);
    });

    it('waits until a worker has time', function () {
        $audit = ($this->start)();

        expect($audit->status)->toBe(AuditStatus::Waiting)->and($audit->progress)->toBe(0);
        Queue::assertPushed(AuditSchedule::class, 1);
    });

    it('does not wait twice', function () {
        $audit = ($this->start)();

        expect(($this->start)()->is($audit))->toBeTrue()
            ->and(app(StartAudit::class)->handle(Schedule::factory()->create())->is($audit))->toBeFalse();
        Queue::assertPushed(AuditSchedule::class, 2);
    });

    it('starts again if the queue has lost an audit', function () {
        $audit = ($this->start)();
        $this->travel(6)->minutes();

        expect(($this->start)()->is($audit))->toBeFalse()
            ->and(Audit::count())->toBe(1);
        Queue::assertPushed(AuditSchedule::class, 2);
    });

    it('checks again what changed while an audit was running', function () {
        $audit = ($this->start)();
        $audit->update(['status' => AuditStatus::Running]);

        expect(($this->start)()->is($audit))->toBeFalse();
        Queue::assertPushed(AuditSchedule::class, 2);
    });

    it('runs every audit only once', function () {
        $this->world->example($this->world->group());
        $audit = ($this->start)();
        $run = fn () => new AuditSchedule($audit->fresh())->handle(app(RunAudit::class));

        $run();
        $run();

        expect($audit->violations()->count())->toBe(1);
    });

    it('says so when an audit fails, and keeps the result before it', function () {
        $this->world->example($this->world->group());
        new AuditSchedule($before = ($this->start)())->handle(app(RunAudit::class));

        $audit = ($this->start)();
        $audit->violations()->create([...$before->violations()->sole()->only(['rule', 'level', 'weeks', 'details']), 'search' => '']);
        new AuditSchedule($audit)->failed(new RuntimeException('Contoh'));

        expect($audit->refresh()->status)->toBe(AuditStatus::Failed)
            ->and($audit->finished_at)->not->toBeNull()
            ->and($audit->violations()->count())->toBe(0)
            ->and($before->violations()->count())->toBe(1);
    });
});

it('refuses to delete what a schedule needs', function (Closure $needed) {
    $group = $this->world->group();
    $this->world->example($group);
    $lecturer = Lecturer::factory()->create();
    $class = $this->world->class(['delivery' => 'field', 'room_id' => null, 'zone_id' => $this->world->campus('Dramaga', 'KEBUN')->id], [$group], [$lecturer]);
    $class->facilities()->attach(Facility::create(['name' => 'Proyektor']));

    expect(fn () => DB::transaction(fn () => $needed($class)->delete()))->toThrow(QueryException::class);
})->with([
    'a room' => [fn (): Model => Room::where('code', 'CLB 1.01')->sole()],
    'a zone' => [fn (ClassSession $class): Model => $class->zone],
    'a group' => [fn (): Model => StudentGroup::sole()],
    'a lecturer' => [fn (): Model => Lecturer::sole()],
    'a course' => [fn (ClassSession $class): Model => $class->course],
    'a facility' => [fn (): Model => Facility::sole()],
    'a semester' => [fn (ClassSession $class): Model => $class->schedule->term],
]);

it('deletes the classes and audits together with their schedule', function () {
    $this->world->example($this->world->group());
    audited();

    $this->world->schedule->delete();

    expect([ClassSession::count(), Audit::count(), AuditViolation::count()])->toBe([0, 0, 0])
        ->and(StudentGroup::count())->toBe(1);
});

it('only stores classes that make sense', function (array $values) {
    expect(fn () => DB::transaction(fn () => $this->world->class($values)))->toThrow(QueryException::class);
})->with([
    'a day without a time' => [['day' => 1, 'start' => null]],
    'a time without a day' => [['day' => null, 'start' => '08:00']],
    'a day that does not exist' => [['day' => 8]],
    'until after midnight' => [['start' => '23:00', 'minutes' => 61]],
    'no length' => [['minutes' => 0]],
    'no weeks' => [['weeks' => 0]],
    'online in a room' => [['delivery' => 'online']],
    'in the field, but nobody says where' => [['delivery' => 'field', 'room_id' => null]],
    'in the field and in a room' => fn () => [['delivery' => 'field', 'zone_id' => 1]],
]);
