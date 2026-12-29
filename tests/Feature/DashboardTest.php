<?php

use App\Academic\Enums\StepFree;
use App\Academic\Models\Room;
use App\Academic\Models\Term;
use App\Enums\Role;
use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Models\Schedule;

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'satu', 'name' => 'Kampus IPB Satu', 'sort_order' => 1]);
    $this->zone = Zone::factory()->for($this->campus)->create(['code' => 'A', 'name' => 'Fakultas A']);
    $this->building = Building::factory()->for($this->campus)->for($this->zone)->create(['name' => 'Gedung Satu']);
});

/** What someone with this role sees on the dashboard. */
function seenBy(Role $role, string $prop): mixed
{
    return test()->actingAs(User::factory()->withRole($role)->create())
        ->get('/dashboard')->assertOk()->inertiaProps($prop);
}

it('sends guests to the login page', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('opens before any map data is loaded', function () {
    Building::query()->delete();
    Zone::query()->delete();
    Campus::query()->delete();

    expect(seenBy(Role::RoomManager, 'campuses'))->toBe([])
        ->and(seenBy(Role::RoomManager, 'counts'))->toBe([]);
});

it('counts what each campus has', function () {
    Campus::factory()->create(['code' => 'dua', 'name' => 'Kampus IPB Dua', 'sort_order' => 2]);
    Building::factory()->for($this->campus)->count(2)->create(['name' => null]);
    $coded = Building::factory()->for($this->campus)->create(['name' => null, 'code' => 'CCR']);
    Room::factory()->for($this->building)->create();
    Room::factory()->for($coded)->create(['synthetic' => true]);

    expect(seenBy(Role::Student, 'counts'))->toBe([
        ['code' => 'satu', 'name' => 'Kampus IPB Satu', 'zones' => 1, 'buildings' => 4, 'named_buildings' => 2, 'rooms' => 2, 'synthetic_rooms' => 1],
        ['code' => 'dua', 'name' => 'Kampus IPB Dua', 'zones' => 0, 'buildings' => 0, 'named_buildings' => 0, 'rooms' => 0, 'synthetic_rooms' => 0],
    ])->and(seenBy(Role::Student, 'campuses.0.code'))->toBe('satu');
});

it('shows the list of missing data only to people who can complete it', function () {
    Room::factory()->for($this->building)->create();

    expect(seenBy(Role::Student, 'gaps'))->toBeNull()
        ->and(seenBy(Role::Lecturer, 'gaps'))->toBeNull()
        ->and(seenBy(Role::Scheduler, 'gaps.rooms'))->toBe(0)
        ->and(seenBy(Role::RoomManager, 'gaps.rooms'))->toBe(1);
});

it('names an estimated zone until someone draws it', function () {
    $this->zone->update(['shape_source' => ShapeSource::Estimate]);
    expect(seenBy(Role::Scheduler, 'gaps.zones'))->toBe([
        ['id' => $this->zone->id, 'name' => 'A Fakultas A', 'campus' => 'satu'],
    ]);

    $this->zone->update(['shape_source' => ShapeSource::Manual]);
    expect(seenBy(Role::Scheduler, 'gaps.zones'))->toBe([]);
});

it('names a building outside all zones once it has rooms', function () {
    $outside = Building::factory()->for($this->campus)->create(['name' => 'Gedung Luar']);
    expect(seenBy(Role::Scheduler, 'gaps.buildings'))->toBe([]);

    Room::factory()->for($outside)->count(2)->create();
    expect(seenBy(Role::Scheduler, 'gaps.buildings'))->toBe([
        ['id' => $outside->id, 'name' => 'Gedung Luar', 'campus' => 'satu'],
    ]);

    $outside->update(['zone_id' => $this->zone->id]);
    expect(seenBy(Role::Scheduler, 'gaps.buildings'))->toBe([]);
});

it('names a campus where no building has a name or a code', function () {
    $this->building->update(['name' => null]);
    expect(seenBy(Role::Scheduler, 'gaps.campuses'))->toBe([['code' => 'satu', 'name' => 'Kampus IPB Satu']]);

    $this->building->update(['code' => 'G1']);
    expect(seenBy(Role::Scheduler, 'gaps.campuses'))->toBe([]);
});

it('does not count an invented name, as nobody knows the building by it', function () {
    $this->building->update(['name' => 'Gedung Fiktif A', 'name_invented' => true]);

    expect(seenBy(Role::Scheduler, 'gaps.campuses'))->toBe([['code' => 'satu', 'name' => 'Kampus IPB Satu']])
        ->and(seenBy(Role::Student, 'counts.0.named_buildings'))->toBe(0);
});

it('counts rooms until it is known whether they can be reached without stairs', function () {
    $room = Room::factory()->for($this->building)->create(['step_free' => StepFree::Unknown]);
    expect(seenBy(Role::RoomManager, 'gaps.rooms'))->toBe(1);

    $room->update(['step_free' => StepFree::No]);
    expect(seenBy(Role::RoomManager, 'gaps.rooms'))->toBe(0);
});

it('counts pairs of zones without a travel time, for people who can enter one', function () {
    expect(seenBy(Role::Scheduler, 'gaps.travel'))->toBe(['missing' => 0, 'outdated' => 1]);

    Zone::factory()->for($this->campus)->create();

    expect(seenBy(Role::Scheduler, 'gaps.travel'))->toBe(['missing' => 2, 'outdated' => 2])
        ->and(seenBy(Role::RoomManager, 'gaps.travel'))->toBeNull();
});

it('starts with the three newest schedules, for people who manage them', function () {
    $schedules = Schedule::factory()->for(Term::factory())->count(4)->create();
    $newest = $schedules->last();
    $newest->audits()->create(['status' => AuditStatus::Done, 'progress' => 100, 'finished_at' => now(), 'summary' => ['problems' => 48]]);

    expect(array_column(seenBy(Role::Scheduler, 'schedules'), 'id'))->toBe($schedules->reverse()->take(3)->pluck('id')->all())
        ->and(seenBy(Role::Scheduler, 'schedules.0'))->toBe([
            'id' => $newest->id,
            'name' => $newest->name,
            'synthetic' => false,
            'term' => $newest->term->name,
            'classes' => 0,
            'added_at' => $newest->created_at->toIso8601String(),
            'added_by' => null,
            'audit' => ['status' => 'done', 'progress' => 100, 'late' => false],
            'problems' => 48,
        ]);
});

it('shows no schedules to anyone else', function (Role $role) {
    Schedule::factory()->create();

    expect(seenBy($role, 'schedules'))->toBeNull();
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager, Role::SuperAdmin]);
