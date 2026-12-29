<?php

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Enums\Role;
use App\Models\User;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Validation\Weeks;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    $this->world = new World;
    $this->schedule = $this->world->schedule;
    $this->address = "/schedules/{$this->schedule->id}";
    $this->actingAs(User::factory()->withRole(Role::Scheduler)->create());
});

/** @return list<string> The codes of the courses, in the order of the list */
function codesInList(string $query = ''): array
{
    return array_column(test()->get(test()->address."/classes{$query}")->assertOk()->inertiaProps('classes.data'), 'code');
}

function courseWithCode(string $code, string $name = 'Contoh'): Course
{
    return Course::factory()->create(['code' => $code, 'name' => $name]);
}

describe('the list of classes', function () {
    it('has what is known about each class, and how many problems it has', function () {
        [$recitation, $lecture] = $this->world->example($this->world->group());
        $ani = Lecturer::factory()->create(['name' => 'Ani Contoh']);
        $recitation->lecturers()->attach($ani, ['weeks' => Weeks::of([1, 2, 3])]);
        $online = $this->world->class([
            'course_id' => courseWithCode('MK103', 'Bahasa Inggris')->id, 'room_id' => null, 'delivery' => 'online',
            'day' => null, 'start' => null, 'weeks' => Weeks::of([1, 3, 5]),
        ]);
        $this->world->check();

        $page = $this->get("{$this->address}/classes")->assertOk();

        expect($page->inertiaProps('classes.data'))->toBe([
            [
                'id' => $recitation->id, 'code' => 'MK101', 'course' => 'Basis Data', 'kind' => 'recitation',
                'groups' => [['TPL A', 3]], 'size' => 38, 'lecturers' => [['name' => 'Ani Contoh', 'weeks' => '1–3']],
                'day' => 1, 'start' => 900, 'minutes' => 50, 'weeks' => null,
                'online' => false, 'room' => 'CLB 1.01', 'place' => 'Cilibende', 'problems' => 1,
            ],
            [
                'id' => $lecture->id, 'code' => 'MK102', 'course' => 'Statistika', 'kind' => 'lecture',
                'groups' => [['TPL A', 3]], 'size' => null, 'lecturers' => [],
                'day' => 1, 'start' => 960, 'minutes' => 100, 'weeks' => null,
                'online' => false, 'room' => 'BRN 2.02', 'place' => 'Baranangsiang', 'problems' => 1,
            ],
            [
                'id' => $online->id, 'code' => 'MK103', 'course' => 'Bahasa Inggris', 'kind' => 'lecture',
                'groups' => [], 'size' => null, 'lecturers' => [],
                'day' => null, 'start' => null, 'minutes' => 100, 'weeks' => '1, 3, 5',
                'online' => true, 'room' => null, 'place' => null, 'problems' => 0,
            ],
        ])
            ->and($page->inertiaProps('schedule.name'))->toBe('Contoh')
            ->and($page->inertiaProps('audit.status'))->toBe('done')
            ->and($page->inertiaProps('result.problems'))->toBe(1)
            ->and($page->inertiaProps('filters'))->toBe(['search' => '', 'without' => '']);
    });

    it('does not know the problems before the first check', function () {
        $this->world->class();

        expect($this->get("{$this->address}/classes")->inertiaProps('classes.data.0.problems'))->toBeNull();
    });

    it('only has the classes of this schedule', function () {
        ClassSession::factory()->for(Schedule::factory()->for($this->schedule->term))->create();

        expect(codesInList())->toBe([]);
    });

    it('finds classes by what people know about them', function (string $search, array $codes) {
        $lecturer = Lecturer::factory()->create(['code' => 'D-07', 'name' => 'Dr. Ani Contoh, M.T.']);
        $this->world->class(['course_id' => courseWithCode('TPL201', 'Basis Data')->id], [$this->world->group('TPL A')], [$lecturer]);
        $this->world->class(['course_id' => courseWithCode('TPL202', 'Statistika 100%')->id, 'room_id' => $this->world->there->id], [$this->world->group('MNJ B')]);
        $this->world->class([
            'course_id' => courseWithCode('TPL203', 'Agronomi')->id, 'room_id' => null, 'delivery' => 'field', 'zone_id' => $this->world->baranangsiang->id,
        ]);

        expect(codesInList('?search='.rawurlencode($search)))->toBe($codes);
    })->with([
        'a course by its code' => ['tpl20', ['TPL201', 'TPL202', 'TPL203']],
        'a course by its name' => ['statis', ['TPL202']],
        'a group' => ['mnj', ['TPL202']],
        'a lecturer by name' => ['ani contoh', ['TPL201']],
        'a lecturer by code' => ['d-07', ['TPL201']],
        'a room' => ['clb 1', ['TPL201']],
        'a campus, also for classes in the field' => ['baranang', ['TPL202', 'TPL203']],
        'a sign that means something in the database' => ['100%', ['TPL202']],
        'nothing' => ['zzz', []],
    ]);

    it('finds the classes that a check could not look at completely', function (string $without, array $codes) {
        $group = $this->world->group();
        $lecturer = Lecturer::factory()->create();
        $add = fn (string $code, array $values = [], array $groups = [], array $lecturers = []) => $this->world
            ->class(['course_id' => courseWithCode($code)->id, 'size' => 30, ...$values], $groups, $lecturers);

        $add('A1', [], [$group], [$lecturer]);
        $add('B1', ['day' => null, 'start' => null], [$group], [$lecturer]);
        $add('C1', ['room_id' => null], [$group], [$lecturer]);
        $add('C2', ['room_id' => null, 'delivery' => 'online'], [$group], [$lecturer]);
        $add('C3', ['room_id' => null, 'delivery' => 'field', 'zone_id' => $this->world->cilibende->id], [$group], [$lecturer]);
        $add('D1', ['size' => null], [$group], [$lecturer]);
        // Nobody needs its size without a room.
        $add('D2', ['size' => null, 'room_id' => null, 'delivery' => 'online'], [$group], [$lecturer]);
        $add('E1', [], [], [$lecturer]);
        $add('F1', [], [$group]);
        $this->world->check();

        expect(codesInList("?without={$without}"))->toBe($codes)
            ->and($this->schedule->result->summary['unchecked'][$without])->toBe(count($codes));
    })->with([
        'time' => ['time', ['B1']],
        'room' => ['room', ['C1']],
        'size' => ['size', ['D1']],
        'groups' => ['groups', ['E1']],
        'lecturers' => ['lecturers', ['F1']],
    ]);

    it('has pages in the order of the courses, and goes back from one that became empty', function () {
        foreach (range(51, 1) as $number) {
            $this->world->class(['course_id' => courseWithCode(sprintf('A%02d', $number))->id]);
        }

        expect(codesInList())->toHaveCount(50)->sequence(...array_map(fn (int $number): string => sprintf('A%02d', $number), range(1, 50)))
            ->and(codesInList('?page=2'))->toBe(['A51']);

        ClassSession::firstWhere('course_id', Course::firstWhere('code', 'A51')->id)->delete();
        $this->get("{$this->address}/classes?page=2")->assertRedirect("{$this->address}/classes?page=1");
    });

    it('ignores a filter that does not exist', function () {
        $this->world->class();

        expect(codesInList('?without=apa'))->toHaveCount(1)
            ->and($this->get("{$this->address}/classes?without=apa")->inertiaProps('filters.without'))->toBe('');
    });
});

describe('the problems of one class', function () {
    beforeEach(function () {
        [$this->recitation, $this->lecture] = $this->world->example($this->world->group());
        // Another problem, which has nothing to do with these two.
        $this->other = $this->world->class(['course_id' => courseWithCode('MK109')->id, 'day' => 7]);
    });

    it('are the only ones that people see after they changed it', function () {
        $this->world->check();

        $all = $this->get($this->address)->assertOk();
        $one = $this->get("{$this->address}?class={$this->lecture->id}")->assertOk();

        expect($all->inertiaProps('class'))->toBeNull()
            ->and(array_column($all->inertiaProps('problems.data'), 'rule'))->toBe(['TRAVEL_TOO_SHORT', 'OUTSIDE_HOURS'])
            ->and($one->inertiaProps('class'))->toMatchArray(['id' => $this->lecture->id, 'code' => 'MK102', 'course' => 'Statistika', 'start' => 960, 'problems' => 1])
            ->and(array_column($one->inertiaProps('problems.data'), 'rule'))->toBe(['TRAVEL_TOO_SHORT'])
            ->and($one->inertiaProps('kinds'))->toBe([['rule' => 'TRAVEL_TOO_SHORT', 'count' => 1]]);
    });

    it('also has them when it is the first of two classes', function () {
        $this->world->check();

        expect($this->get("{$this->address}?class={$this->recitation->id}")->inertiaProps('problems.data'))->toHaveCount(1);
    });

    it('goes on without a class that is gone or belongs to another schedule', function () {
        $this->world->check();
        $elsewhere = ClassSession::factory()->for(Schedule::factory()->for($this->schedule->term))->create();

        foreach ([$elsewhere->id, 999_999, 'apa'] as $class) {
            $page = $this->get("{$this->address}?class={$class}")->assertOk();
            expect($page->inertiaProps('class'))->toBeNull()->and($page->inertiaProps('problems.data'))->toHaveCount(2);
        }
    });

    it('says which classes a problem is about, so people can change them', function () {
        $this->world->check();
        $classes = fn (): array => [
            $this->get($this->address)->inertiaProps('problems.data.0.first.id'),
            $this->get($this->address)->inertiaProps('problems.data.0.second.id'),
        ];

        expect($classes())->toBe([$this->recitation->id, $this->lecture->id])
            ->and($this->get($this->address)->inertiaProps('problems.data.1.second'))->toBeNull();

        // Until the next check is done, the problem is still there.
        Queue::fake();
        $this->delete("{$this->address}/classes/{$this->lecture->id}")->assertRedirect();
        expect($classes())->toBe([$this->recitation->id, null]);
    });
});

it('shows in the change log who taught a class, as long as that person is known', function () {
    $ani = Lecturer::factory()->create(['name' => 'Ani Contoh']);
    $budi = Lecturer::factory()->create(['name' => 'Budi Contoh']);
    $class = $this->world->class(['course_id' => courseWithCode('MK101', 'Basis Data')->id], [], [$ani->id => Weeks::of([1, 2, 3]), $budi->id => null]);
    $this->delete("{$this->address}/classes/{$class->id}")->assertRedirect();
    $budi->delete();

    $entry = $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create())->get('/change-log?kind=class')->assertOk()->inertiaProps('entries.data.0');

    expect($entry)->toMatchArray(['kind' => 'class', 'name' => 'MK101 Basis Data', 'event' => 'deleted', 'schedule' => 'Contoh'])
        ->and(collect($entry['changes'])->firstWhere('field', 'lecturers')['old'])->toBe([['Ani Contoh', '1–3'], [null, null]]);
});
