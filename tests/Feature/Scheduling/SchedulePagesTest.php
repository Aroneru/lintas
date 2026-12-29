<?php

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\Term;
use App\Enums\Role;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Scheduling\Actions\StartAudit;
use App\Scheduling\AuditData;
use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Jobs\AuditSchedule;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\AuditViolation;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Travel\Models\TravelRoute;
use App\Validation\Rule;
use Illuminate\Support\Facades\Queue;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    $this->world = new World;
    $this->address = "/schedules/{$this->world->schedule->id}";
    $this->scheduler = User::factory()->withRole(Role::Scheduler)->create(['name' => 'Penjadwal Uji']);
});

/** Checks the schedule. Without a fake queue, the result is there at once. */
function checkSchedule(): Audit
{
    return app(StartAudit::class)->handle(test()->world->schedule);
}

/**
 * What a scheduler sees on the page of the schedule.
 *
 * @param  array<string, mixed>  $filters
 */
function onSchedulePage(string $prop, array $filters = []): mixed
{
    return test()->actingAs(test()->scheduler)
        ->get(test()->address.'?'.http_build_query($filters))->assertOk()->inertiaProps($prop);
}

/**
 * @param  array<string, mixed>  $filters
 * @return list<string> Such as "TRAVEL_TOO_SHORT MK101"
 */
function problemsShown(array $filters = []): array
{
    return array_map(
        fn (array $problem): string => "{$problem['rule']} {$problem['first']['code']}",
        onSchedulePage('problems.data', $filters),
    );
}

it('is only for people who manage schedules', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/schedules')->assertForbidden();
    $this->get($this->address)->assertForbidden();
    $this->post("{$this->address}/audits")->assertForbidden();
    $this->delete($this->address)->assertForbidden();
    expect(Schedule::count())->toBe(1)->and(Audit::count())->toBe(0);
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager, Role::SuperAdmin]);

describe('the list', function () {
    it('has the newest semester first, and says what is wrong with each schedule', function () {
        $this->world->example($this->world->group());
        checkSchedule();
        $later = Term::factory()->create([
            'name' => 'Genap 2026/2027', 'starts_on' => '2027-01-25', 'midterm_from' => '2027-03-15',
            'midterm_until' => '2027-03-27', 'finals_from' => '2027-05-24', 'finals_until' => '2027-06-05',
        ]);
        $new = Schedule::factory()->for($later)->create(['name' => 'Baru', 'synthetic' => true, 'created_by' => $this->scheduler->id]);

        expect($this->actingAs($this->scheduler)->get('/schedules')->assertOk()->inertiaProps('schedules.data'))->toBe([
            [
                'id' => $new->id,
                'name' => 'Baru',
                'synthetic' => true,
                'term' => 'Genap 2026/2027',
                'classes' => 0,
                'added_at' => $new->created_at->toIso8601String(),
                'added_by' => 'Penjadwal Uji',
                'audit' => null,
                'problems' => null,
            ],
            [
                'id' => $this->world->schedule->id,
                'name' => 'Contoh',
                'synthetic' => false,
                'term' => $this->world->schedule->term->name,
                'classes' => 2,
                'added_at' => $this->world->schedule->created_at->toIso8601String(),
                'added_by' => null,
                'audit' => ['status' => 'done', 'progress' => 100, 'late' => false],
                'problems' => 1,
            ],
        ]);
    });

    it('has the newest version of a semester first', function () {
        $newer = Schedule::factory()->for($this->world->schedule->term)->create();

        expect(array_column($this->actingAs($this->scheduler)->get('/schedules')->inertiaProps('schedules.data'), 'id'))
            ->toBe([$newer->id, $this->world->schedule->id]);
    });
});

describe('the page of a schedule', function () {
    it('says who has a problem, with which classes, where, and the minutes', function () {
        $group = $this->world->group('TPL A');
        $lecturer = Lecturer::factory()->create(['name' => 'Ani Contoh']);
        foreach ($this->world->example($group) as $class) {
            $class->lecturers()->attach($lecturer);
        }
        checkSchedule();

        expect(onSchedulePage('problems.data'))->toEqual([[
            'id' => AuditViolation::sole()->id,
            'rule' => 'TRAVEL_TOO_SHORT',
            'level' => 'broken',
            'weeks' => null,
            'gap' => 10,
            'buffer' => 5,
            'shortfall' => 15,
            'way' => [$this->world->cilibende->id, $this->world->baranangsiang->id],
            'first' => [
                'code' => 'MK101', 'course' => 'Basis Data', 'kind' => 'recitation', 'groups' => [['TPL A', 3]], 'size' => 38,
                'day' => 1, 'start' => 900, 'minutes' => 50, 'online' => false, 'room' => 'CLB 1.01', 'place' => 'Cilibende',
            ],
            'second' => [
                'code' => 'MK102', 'course' => 'Statistika', 'kind' => 'lecture', 'groups' => [['TPL A', 3]], 'size' => null,
                'day' => 1, 'start' => 960, 'minutes' => 100, 'online' => false, 'room' => 'BRN 2.02', 'place' => 'Baranangsiang',
            ],
            'groups' => [['TPL A', 3]],
            'lecturers' => ['Ani Contoh'],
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
        ]]);
    });

    it('has the names that lecturers have now, and none for someone who is gone', function () {
        [$ani, $budi] = Lecturer::factory()->count(2)->sequence(['name' => 'Ani Contoh'], ['name' => 'Budi Contoh'])->create();
        $this->world->class(lecturers: [$ani, $budi]);
        $class = $this->world->class(['room_id' => $this->world->there->id], lecturers: [$ani, $budi]);
        checkSchedule();
        $ani->update(['name' => 'Ani Baru']);
        ClassSession::all()->each(fn (ClassSession $class) => $class->lecturers()->detach($budi));
        $budi->delete();

        expect(onSchedulePage('problems.data.0.lecturers'))->toBe(['Ani Baru', null]);
    });

    it('says in which weeks there is a problem, unless it is every week', function () {
        $group = $this->world->group();
        $this->world->class(groups: [$group]);
        $this->world->class(['room_id' => $this->world->there->id, 'weeks' => 0b11111110], [$group]);
        checkSchedule();

        expect(onSchedulePage('problems.data.0.weeks'))->toBe('1–7');
    });

    it('sums up the result, with what could not be checked', function () {
        $this->freezeSecond();
        $this->world->example($this->world->group());
        checkSchedule();

        expect(onSchedulePage('result'))->toEqual([
            'at' => now()->toIso8601String(),
            'classes' => 2,
            'problems' => 1,
            'levels' => ['broken' => 1, 'tight' => 0, 'unknown' => 0],
            'unchecked' => ['time' => 0, 'room' => 0, 'size' => 1, 'groups' => 0, 'lecturers' => 2],
            'capped' => false,
            'outdated' => false,
        ])->and(onSchedulePage('schedule'))->toEqual([
            'id' => $this->world->schedule->id,
            'name' => 'Contoh',
            'synthetic' => false,
            'term' => $this->world->schedule->term->name,
            'classes' => 2,
            'added_at' => $this->world->schedule->created_at->toIso8601String(),
            'added_by' => null,
        ]);
    });

    it('says when there are more problems of a kind than it keeps', function (int $problems, bool $capped) {
        $this->world->class(['size' => 41]);
        $audit = checkSchedule();
        $audit->update(['summary' => [...$audit->refresh()->summary, 'rules' => ['LECTURER_OVERLAP' => $problems]]]);

        expect(onSchedulePage('result.capped'))->toBe($capped);
    })->with([[1000, false], [1001, true]]);

    it('starts with travel, and with the worst and the impossible ones', function () {
        $busy = $this->world->group('Dua kelas');
        $this->world->class(['course_id' => Course::factory()->create(['code' => 'BENTROK'])->id, 'day' => 6], [$busy]);
        $this->world->class(['day' => 6, 'room_id' => null], [$busy]);
        $move = function (string $code, Zone $from, Zone $to, string $start): void {
            $group = $this->world->group($code);
            $this->world->class(['course_id' => Course::factory()->create(['code' => $code])->id, 'room_id' => $this->world->room($from, "A {$code}")->id], [$group]);
            $this->world->class(['room_id' => $this->world->room($to, "B {$code}")->id, 'start' => $start], [$group]);
        };
        foreach (['JEDA-18' => '09:58', 'JEDA-0' => '09:40', 'JEDA-10' => '09:50'] as $code => $start) {
            $move($code, $this->world->cilibende, $this->world->baranangsiang, $start);
        }
        // Impossible, though it misses fewer minutes than a tight one: 9 on
        // foot and 2 extra in 8 minutes.
        $fem = $this->world->campus('Dramaga', 'FEM');
        $ccr = Zone::factory()->for($fem->campus)->create(['code' => 'CCR']);
        TravelRoute::factory()->create(['from_zone_id' => $fem->id, 'to_zone_id' => $ccr->id]);
        $move('DEKAT', $fem, $ccr, '09:48');
        checkSchedule();

        expect(problemsShown())->toBe([
            'TRAVEL_TOO_SHORT JEDA-0', 'TRAVEL_TOO_SHORT JEDA-10', 'TRAVEL_TOO_SHORT DEKAT', 'TRAVEL_TOO_SHORT JEDA-18', 'GROUP_OVERLAP BENTROK',
        ])->and(array_column(onSchedulePage('problems.data'), 'level'))->toBe(['broken', 'broken', 'broken', 'tight', 'broken'])
            ->and(array_column(onSchedulePage('problems.data'), 'shortfall'))->toBe([23, 13, 3, 5, null]);
    });

    it('has a place in the order for every kind of problem', function () {
        expect(AuditData::ORDER)->toHaveCount(count(Rule::cases()))->toContain(...Rule::cases());
    });

    it('shows 50 problems at a time', function () {
        for ($number = 0; $number < 51; $number++) {
            $this->world->class(['day' => null, 'start' => null, 'size' => 41, 'course_id' => $course ??= Course::factory()->create()->id]);
        }
        checkSchedule();

        expect(onSchedulePage('problems.total'))->toBe(51)
            ->and(onSchedulePage('problems.data', ['search' => 'CLB']))->toHaveCount(50)
            ->and(onSchedulePage('problems.data', ['page' => 2]))->toHaveCount(1)
            ->and(onSchedulePage('problems.prev_page_url', ['search' => 'CLB', 'page' => 2]))->toContain('search=CLB');
        $this->get("{$this->address}?page=3")->assertRedirect("{$this->address}?page=2");
    });

    describe('with a search', function () {
        beforeEach(function () {
            [$first, $second] = $this->world->example($this->world->group('TPL A'));
            $first->lecturers()->attach(Lecturer::factory()->create(['code' => 'D-77', 'name' => 'Ani Contoh']));
            $second->lecturers()->attach(Lecturer::factory()->create(['name' => 'Dodi Contoh']));
            $this->world->class([
                'course_id' => Course::factory()->create(['code' => 'MK201', 'name' => 'Kadar 50%_'])->id,
                'room_id' => $this->world->room($this->world->campus('Dramaga', 'FEM'), 'FEM 3.03')->id, 'size' => 41,
            ], [$this->world->group('TPL B')], [Lecturer::factory()->create(['name' => 'Budi Contoh'])]);
            checkSchedule();
        });

        it('finds groups, courses, rooms, places and lecturers', function (string $search, array $found) {
            expect(problemsShown(['search' => $search]))->toBe($found);
        })->with([
            'nothing' => ['', ['TRAVEL_TOO_SHORT MK101', 'ROOM_TOO_SMALL MK201']],
            'a group' => ['tpl a', ['TRAVEL_TOO_SHORT MK101']],
            'the code of a course' => ['mk102', ['TRAVEL_TOO_SHORT MK101']],
            'the name of a course' => ['basis', ['TRAVEL_TOO_SHORT MK101']],
            'a room' => ['FEM 3.03', ['ROOM_TOO_SMALL MK201']],
            'a place' => ['  baranangsiang ', ['TRAVEL_TOO_SHORT MK101']],
            'the lecturer of the first class' => ['ani', ['TRAVEL_TOO_SHORT MK101']],
            'the lecturer of the second class' => ['dodi', ['TRAVEL_TOO_SHORT MK101']],
            'the code of a lecturer' => ['d-77', ['TRAVEL_TOO_SHORT MK101']],
            'a percent sign' => ['50%_', ['ROOM_TOO_SMALL MK201']],
            'someone without a problem' => ['Cici', []],
        ]);

        it('counts what it found for each kind', function () {
            $kind = fn (string $rule): array => ['rule' => $rule, 'count' => 1];

            expect(onSchedulePage('kinds'))->toBe([$kind('TRAVEL_TOO_SHORT'), $kind('ROOM_TOO_SMALL')])
                ->and(onSchedulePage('kinds', ['search' => 'TPL B']))->toBe([$kind('ROOM_TOO_SMALL')])
                // The other kinds stay in sight, or nobody could choose them.
                ->and(onSchedulePage('kinds', ['kind' => 'ROOM_TOO_SMALL']))->toBe([$kind('TRAVEL_TOO_SHORT'), $kind('ROOM_TOO_SMALL')])
                ->and(onSchedulePage('kinds', ['kind' => 'ROOM_TOO_SMALL', 'search' => 'TPL A']))
                ->toBe([$kind('TRAVEL_TOO_SHORT'), ['rule' => 'ROOM_TOO_SMALL', 'count' => 0]]);
        });

        it('shows one kind of problem', function () {
            expect(problemsShown(['kind' => 'ROOM_TOO_SMALL']))->toBe(['ROOM_TOO_SMALL MK201'])
                ->and(problemsShown(['kind' => 'ROOM_TOO_SMALL', 'search' => 'TPL A']))->toBe([])
                ->and(onSchedulePage('filters', ['kind' => 'ROOM_TOO_SMALL', 'search' => ' TPL  A']))->toBe(['search' => 'TPL A', 'kind' => 'ROOM_TOO_SMALL'])
                ->and(onSchedulePage('filters', ['kind' => 'APA', 'search' => ['x']]))->toBe(['search' => '', 'kind' => '']);
        });
    });

    it('says how far a check is', function () {
        Queue::fake();
        expect(onSchedulePage('audit'))->toBeNull();

        $audit = checkSchedule();
        expect(onSchedulePage('audit'))->toBe(['status' => 'waiting', 'progress' => 0, 'late' => false])
            ->and(onSchedulePage('result'))->toBeNull()
            ->and(onSchedulePage('kinds'))->toBe([])
            ->and(onSchedulePage('problems'))->toBeNull();

        $audit->update(['status' => AuditStatus::Running, 'progress' => 50, 'started_at' => now()]);
        expect(onSchedulePage('audit'))->toBe(['status' => 'running', 'progress' => 50, 'late' => false]);
    });

    it('says when a check takes longer than usual', function (AuditStatus $status) {
        Queue::fake();
        checkSchedule()->update(['status' => $status, 'started_at' => $status === AuditStatus::Waiting ? null : now()]);

        $this->travel(29)->seconds();
        expect(onSchedulePage('audit.late'))->toBeFalse();
        $this->travel(2)->seconds();
        expect(onSchedulePage('audit.late'))->toBe($status !== AuditStatus::Failed);
    })->with([AuditStatus::Waiting, AuditStatus::Running, AuditStatus::Failed]);

    it('keeps the last result in sight during another check, and after one that failed', function () {
        $this->world->class(['size' => 41]);
        checkSchedule();
        Queue::fake();

        $again = checkSchedule();
        expect(onSchedulePage('audit.status'))->toBe('waiting')
            ->and(onSchedulePage('result.problems'))->toBe(1)
            ->and(onSchedulePage('problems.total'))->toBe(1);

        (new AuditSchedule($again))->failed(null);
        expect(onSchedulePage('audit.status'))->toBe('failed')
            ->and(onSchedulePage('result.problems'))->toBe(1);
    });

    it('says when something changed after the check, except while another one is on its way', function () {
        $this->world->class();
        checkSchedule();
        expect(onSchedulePage('result.outdated'))->toBeFalse()
            ->and(onSchedulePage('result.problems'))->toBe(0);

        $this->world->here->update(['capacity' => 10]);
        expect(onSchedulePage('result.outdated'))->toBeTrue();

        Queue::fake();
        checkSchedule();
        expect(onSchedulePage('result.outdated'))->toBeFalse();
    });
});

it('checks a schedule again when someone asks for it, but not twice at once', function () {
    Queue::fake();

    $this->actingAs($this->scheduler)->from($this->address)->post("{$this->address}/audits")->assertRedirect($this->address);
    $this->post("{$this->address}/audits")->assertRedirect($this->address);

    expect(Audit::sole()->only(['schedule_id', 'started_by']))->toBe(['schedule_id' => $this->world->schedule->id, 'started_by' => $this->scheduler->id]);
    Queue::assertPushed(AuditSchedule::class, 1);
});

it('deletes a schedule with its classes and results, and writes that down', function () {
    $this->world->example($this->world->group());
    checkSchedule();

    $this->actingAs($this->scheduler)->delete($this->address)->assertRedirect('/schedules')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Jadwal Contoh dihapus']);

    expect([Schedule::count(), ClassSession::count(), Audit::count(), AuditViolation::count(), Course::count()])->toBe([0, 0, 0, 0, 2])
        ->and(Activity::sole()->only(['event', 'subject_type', 'causer_id']))->toBe(['event' => 'deleted', 'subject_type' => 'schedule', 'causer_id' => $this->scheduler->id])
        ->and(Activity::sole()->attribute_changes['old']['classes'])->toBe(2);
});

it('goes to the list when someone else just deleted the schedule', function (string $method, string $path) {
    $this->world->schedule->delete();

    $this->actingAs($this->scheduler)->call($method, $this->address.$path)->assertRedirect('/schedules')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Data ini sudah dihapus orang lain.']);
})->with([
    'and this one opens it' => ['GET', ''],
    'and this one checks it' => ['POST', '/audits'],
    'and this one deletes it' => ['DELETE', ''],
]);

it('has no page for an address that is no number', function () {
    $this->actingAs($this->scheduler)->get('/schedules/apa')->assertNotFound();
});
