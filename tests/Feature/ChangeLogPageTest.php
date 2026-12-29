<?php

use App\Academic\Actions\SaveRoom;
use App\Academic\Enums\RoomType;
use App\Academic\Models\Lecturer;
use App\Academic\Models\Room;
use App\Academic\Models\Term;
use App\Academic\RoomData;
use App\ChangeLog\ChangeLog;
use App\Enums\Role;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use Database\Factories\Square;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = User::factory()->withRole(Role::SuperAdmin)->create(['name' => 'Super Admin Contoh']);
    $this->manager = User::factory()->withRole(Role::RoomManager)->create(['name' => 'Pengelola Contoh']);
    $this->campus = Campus::factory()->create(['code' => 'satu', 'name' => 'Kampus IPB Satu']);
    $this->building = Building::factory()->for($this->campus)->create(['name' => 'Gedung Satu']);
});

/** Saves a room as the room manager. */
function changeRoom(int $capacity, ?Room $room = null): Room
{
    test()->actingAs(test()->manager);

    return app(SaveRoom::class)->handle(new RoomData('G1 1.01', test()->building->id, 1, $capacity, RoomType::Classroom, facilities: ['AC']), $room);
}

/** @return array<int, array<string, mixed>> */
function entries(string $filter = ''): array
{
    return test()->actingAs(test()->admin)->get("/change-log{$filter}")->assertOk()->inertiaProps('entries.data');
}

it('is only for super admins', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create())->get('/change-log')->assertForbidden();
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::Scheduler, Role::RoomManager]);

it('sends guests to the login page', function () {
    $this->get('/change-log')->assertRedirect('/login');
});

it('says who changed what, with the newest first', function () {
    $this->travelTo('2026-12-21 08:15:00');
    $room = changeRoom(40);
    $this->travelTo('2026-12-21 09:30:00');
    changeRoom(50, $room);

    [$update, $create] = entries();

    expect($update)->toMatchArray([
        'at' => '2026-12-21T09:30:00+07:00',
        'kind' => 'room',
        'name' => 'G1 1.01',
        'event' => 'updated',
        'source' => null,
        'by' => ['name' => 'Pengelola Contoh'],
        'redrawn' => false,
        'changes' => [['field' => 'capacity', 'old' => 40, 'new' => 50]],
    ])
        ->and($create['event'])->toBe('created')
        ->and($create['changes'])->toContain(['field' => 'building', 'old' => null, 'new' => 'Gedung Satu'])
        // The number of a building says nothing next to its name.
        ->and(array_column($create['changes'], 'field'))->not->toContain('building_id', 'note');
});

it('shows both areas when an outline changes, and not the outline itself', function () {
    $zone = Zone::factory()->for($this->campus)->create(['code' => 'A', 'name' => 'Fakultas A', 'shape' => Square::shape(100)]);

    $this->actingAs($this->manager)->patch("/map/zones/{$zone->id}", [
        'code' => 'A',
        'name' => 'Fakultas A',
        'shape' => Square::geoJson(200),
        'version' => $zone->updated_at->toDateTimeString(),
    ])->assertSessionHasNoErrors();

    [$entry] = entries();

    expect($entry)->toMatchArray(['kind' => 'zone', 'name' => 'A Fakultas A', 'event' => 'updated', 'redrawn' => true])
        ->and(array_column($entry['changes'], 'field'))->toBe(['area_m2'])
        ->and($entry['changes'][0]['old'])->toEqualWithDelta(10_000, 100)
        ->and($entry['changes'][0]['new'])->toEqualWithDelta(40_000, 400);
});

it('still makes sense when the person or the room is gone', function () {
    $room = changeRoom(40);
    $this->delete("/rooms/{$room->id}")->assertRedirect();
    $this->actingAs($this->admin)->delete("/users/{$this->manager->id}")->assertRedirect();

    [$account, $delete] = entries();

    expect($account)->toMatchArray(['kind' => 'user', 'name' => null, 'event' => 'deleted', 'by' => ['name' => 'Super Admin Contoh']])
        ->and($delete)->toMatchArray(['kind' => 'room', 'name' => 'G1 1.01', 'event' => 'deleted', 'by' => ['name' => null]]);
});

it('names a lecturer only as long as the lecturer is there', function () {
    $lecturer = Lecturer::factory()->create(['code' => 'D01', 'name' => 'Ani Contoh']);
    ChangeLog::record($lecturer, fn () => $lecturer->times()->create([
        'term_id' => Term::factory()->create(['name' => 'Gasal 2026/2027'])->id, 'day' => 1, 'from' => '08:00', 'until' => '10:00',
    ]));

    [$entry] = entries();
    expect($entry)->toMatchArray([
        'kind' => 'lecturer',
        'name' => 'Ani Contoh',
        'changes' => [['field' => 'times', 'old' => [], 'new' => [['day' => 1, 'from' => '08:00', 'until' => '10:00', 'term' => 'Gasal 2026/2027']]]],
    ])
        ->and(Activity::sole()->toJson())->not->toContain('Ani', 'D01');

    $lecturer->delete();
    expect(entries()[0]['name'])->toBeNull();
});

it('only looks for lecturers if an entry is about one', function () {
    changeRoom(40);
    $asked = [];
    DB::listen(function (QueryExecuted $query) use (&$asked) {
        $asked[] = $query->sql;
    });

    entries();
    expect(implode("\n", $asked))->toContain('"activity_log"')->not->toContain('"lecturers"');
});

it('keeps apart what a person did and what a command did', function () {
    Auth::logout();
    app(SaveRoom::class)->all([[new RoomData('G1 1.02', $this->building->id, 1, 40, RoomType::Classroom), new Room]], ['source' => 'import']);

    expect(entries()[0])->toMatchArray(['by' => null, 'source' => 'import']);
});

it('finds entries by kind and by person', function () {
    changeRoom(40);
    $this->actingAs($this->admin)->patch("/users/{$this->manager->id}", [
        'name' => $this->manager->name, 'email' => $this->manager->email, 'roles' => ['scheduler'],
    ])->assertSessionHasNoErrors();

    expect(array_column(entries(), 'kind'))->toBe(['user', 'room'])
        ->and(array_column(entries('?kind=room'), 'kind'))->toBe(['room'])
        ->and(array_column(entries("?person={$this->admin->id}"), 'kind'))->toBe(['user'])
        ->and(entries("?kind=room&person={$this->admin->id}"))->toBe([])
        // A filter that doesn't exist is no filter.
        ->and(entries('?kind=gate&person=abc'))->toHaveCount(2)
        ->and(entries('?kind[]=room'))->toHaveCount(2);

    $page = $this->get('/change-log?kind=room');
    expect($page->inertiaProps('filters'))->toBe(['kind' => 'room', 'person' => ''])
        ->and($page->inertiaProps('kinds'))->toBe([
            'user', 'campus', 'zone', 'building', 'room', 'term', 'course', 'student_group', 'lecturer',
            'schedule', 'class', 'schedule_rules', 'travel_run', 'travel_override', 'travel_settings',
        ])
        ->and($page->inertiaProps('people'))->toBe([
            ['id' => $this->manager->id, 'name' => 'Pengelola Contoh'],
            ['id' => $this->admin->id, 'name' => 'Super Admin Contoh'],
        ]);
});
