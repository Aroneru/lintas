<?php

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Enums\Role;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'satu', 'name' => 'Kampus IPB Satu', 'sort_order' => 1]);
    $this->building = Building::factory()->for($this->campus)->create(['name' => 'Gedung Hijau', 'code' => 'GH']);
    $this->manager = User::factory()->withRole(Role::RoomManager)->create();
    $this->student = User::factory()->withRole(Role::Student)->create();
});

/**
 * What the form sends.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function roomForm(array $values = []): array
{
    return [
        'code' => 'GH 1.01',
        'building_id' => test()->building->id,
        'floor' => '1',
        'capacity' => '40',
        'type' => 'classroom',
        'step_free' => 'unknown',
        'status' => 'active',
        'other_facilities' => '',
        'aliases' => '',
        'managed_by' => '',
        'note' => '',
        ...$values,
    ];
}

/** @return list<string> Codes of the rooms in the list, in order */
function listed(string $query): array
{
    return array_column(test()->get("/rooms?{$query}")->assertOk()->inertiaProps('rooms.data'), 'code');
}

it('sends guests to the login page', function () {
    $this->get('/rooms')->assertRedirect('/login');
});

it('shows rooms to everyone, and the internal note only to room managers', function () {
    $room = Room::factory()->for($this->building)->create(['code' => 'GH 1.01', 'note' => 'Kunci di loket']);

    $this->actingAs($this->student)->get('/rooms')->assertOk()->assertDontSee('loket')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('rooms/index')
            ->where('rooms.data.0.code', 'GH 1.01')
            ->where('rooms.data.0.building', 'Gedung Hijau')
            ->where('rooms.data.0.campus', 'Kampus IPB Satu'));
    $this->get("/rooms/{$room->id}")->assertOk()->assertDontSee('loket');

    $this->actingAs($this->manager)->get("/rooms/{$room->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('rooms/show')
            ->where('room.note', 'Kunci di loket'));
});

it('names the zone, because buildings in different zones can have the same name', function () {
    foreach (['FPIK', 'FAPET'] as $code) {
        $zone = Zone::factory()->for($this->campus)->create(['code' => $code]);
        $wing = Building::factory()->for($this->campus)->for($zone)->create(['name' => 'Wing 7']);
        Room::factory()->for($wing)->create(['code' => "{$code} 7.01"]);
    }

    $this->actingAs($this->manager)->get('/rooms')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('rooms.data.0.building', 'Wing 7, zona FAPET')
        ->where('rooms.data.1.building', 'Wing 7, zona FPIK'));

    $choices = $this->get('/rooms/create')->inertiaProps('buildings');
    expect($choices)->toHaveCount(1)
        ->and($choices[0]['campus'])->toBe('Kampus IPB Satu')
        ->and(array_column($choices[0]['buildings'], 'name'))->toBe(['Gedung Hijau', 'Wing 7, zona FAPET', 'Wing 7, zona FPIK']);
});

it('filters rooms', function (string $query, array $codes) {
    $other = Building::factory()->for(Campus::factory()->create(['code' => 'dua', 'sort_order' => 2]))->create(['name' => 'Gedung Biru']);
    Room::factory()->for($this->building)->create(['code' => 'A', 'capacity' => 40, 'step_free' => StepFree::Yes]);
    Room::factory()->for($this->building)->create(['code' => 'B', 'capacity' => 100, 'type' => RoomType::Auditorium]);
    Room::factory()->for($other)->create(['code' => 'C', 'capacity' => 120, 'step_free' => StepFree::Yes, 'status' => RoomStatus::Renovation])
        ->aliases()->create(['code' => 'LAMA_7']);

    $this->actingAs($this->student);
    expect(listed($query))->toBe($codes);
})->with([
    'nothing' => ['', ['A', 'B', 'C']],
    'a campus' => ['campus=dua', ['C']],
    'a type' => ['type=auditorium', ['B']],
    'enough seats' => ['capacity=100', ['B', 'C']],
    'step-free access' => ['step_free=yes', ['A', 'C']],
    'a status' => ['status=renovation', ['C']],
    'a name of a building' => ['search=biru', ['C']],
    'a code of a building' => ['search=gh', ['A', 'B']],
    'a former code' => ['search=lama_', ['C']],
    'a wildcard is just a character' => ['search=%25', []],
    'everything together' => ['search=gedung&campus=satu&type=classroom&capacity=40&step_free=yes&status=active', ['A']],
    'values that make no sense' => ['campus=x&type=x&capacity=x&step_free=x&status=x', ['A', 'B', 'C']],
]);

it('shows the rooms of one building, which the map links to', function () {
    Room::factory()->for($this->building)->create(['code' => 'A']);
    Room::factory()->create(['code' => 'B']);

    $this->actingAs($this->student)->get("/rooms?building={$this->building->id}")
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('rooms.data', 1)
            ->where('building', ['id' => $this->building->id, 'name' => 'Gedung Hijau']));
});

it('keeps the filters on the next page, with the same number of queries for any number of rooms', function () {
    $this->actingAs($this->student);
    Room::factory()->for($this->building)->count(2)->create();
    $this->get('/rooms'); // Also reads what stays in memory, such as the roles.
    DB::enableQueryLog();
    $this->get('/rooms');
    $forTwo = count(DB::getQueryLog());

    Room::factory()->count(60)->create(['capacity' => 80]);
    DB::flushQueryLog();
    $this->get('/rooms?capacity=80')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('rooms.data', 50)
        ->where('rooms.total', 60)
        ->where('rooms.next_page_url', fn (string $url) => str_contains($url, 'capacity=80&page=2')));

    expect(count(DB::getQueryLog()))->toBe($forTwo);
});

it('only lets room managers change something', function (Role $role) {
    $room = Room::factory()->for($this->building)->create();
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/rooms/create')->assertForbidden();
    $this->post('/rooms', roomForm())->assertForbidden();
    $this->get("/rooms/{$room->id}/edit")->assertForbidden();
    $this->patch("/rooms/{$room->id}", roomForm())->assertForbidden();
    $this->delete("/rooms/{$room->id}")->assertForbidden();
    $this->post("/rooms/{$room->id}/blocks", [])->assertForbidden();
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::Scheduler, Role::SuperAdmin]);

it('adds a room', function () {
    Facility::create(['name' => 'AC']);

    $this->actingAs($this->manager)->post('/rooms', roomForm([
        'code' => '  GH   1.01 ',
        'facilities' => ['AC'],
        'other_facilities' => 'papan tulis,  mikrofon ,, ac',
        'aliases' => 'GH101; Ruang Lama',
        'note' => 'Kunci di loket',
    ]))->assertRedirect('/rooms/'.Room::sole()->id);

    expect(Room::sole())
        ->code->toBe('GH 1.01')
        ->capacity->toBe(40)
        ->managed_by->toBeNull()
        ->synthetic->toBeFalse()
        ->facilities->pluck('name')->all()->toBe(['AC', 'mikrofon', 'papan tulis'])
        ->aliases->pluck('code')->all()->toBe(['GH101', 'Ruang Lama']);
});

it('refuses values that can\'t be right', function (array $values, string $field) {
    Room::factory()->for($this->building)->create(['code' => 'TERPAKAI']);

    $this->actingAs($this->manager)->post('/rooms', roomForm($values))->assertSessionHasErrors($field);
    expect(Room::count())->toBe(1);
})->with([
    'no code' => [['code' => ''], 'code'],
    'a code in use, in other capitals' => [['code' => 'terpakai'], 'code'],
    'another code in use' => [['aliases' => 'terpakai'], 'aliases'],
    'a code of an invented room' => [['code' => 'SIN-GH-1'], 'code'],
    'no building' => [['building_id' => ''], 'building_id'],
    'a building that is gone' => [['building_id' => 0], 'building_id'],
    'a floor too high' => [['floor' => '61'], 'floor'],
    'no seats' => [['capacity' => '0'], 'capacity'],
    'half a seat' => [['capacity' => '40.5'], 'capacity'],
    'an unknown type' => [['type' => 'kelas'], 'type'],
]);

it('changes a room and writes down what became different', function () {
    $room = Room::factory()->for($this->building)->create(['code' => 'GH 1.01', 'capacity' => 40]);
    $room->aliases()->create(['code' => 'LAMA']);

    $this->actingAs($this->manager)->patch("/rooms/{$room->id}", roomForm([
        'capacity' => '60',
        'other_facilities' => 'AC',
        'version' => $room->updated_at->toDateTimeString(),
    ]))->assertRedirect("/rooms/{$room->id}")->assertSessionHasNoErrors();

    $changes = Activity::where('event', 'updated')->sole()->attribute_changes;
    expect($changes['old'])->toEqual(['capacity' => 40, 'facilities' => [], 'aliases' => ['LAMA']])
        ->and($changes['attributes'])->toEqual(['capacity' => 60, 'facilities' => ['AC'], 'aliases' => []]);
});

it('never overwrites a change by someone else', function () {
    $room = Room::factory()->for($this->building)->create(['code' => 'GH 1.01', 'capacity' => 40]);
    $seen = $room->updated_at->toDateTimeString();
    $this->travel(1)->minutes();
    $room->update(['capacity' => 45]);

    $this->actingAs($this->manager)->patch("/rooms/{$room->id}", roomForm(['capacity' => '60', 'version' => $seen]))
        ->assertSessionHasErrors(['version' => __('common.changed_meanwhile')]);
    expect($room->fresh()->capacity)->toBe(45);
});

it('goes back to the list when someone else just deleted the room', function () {
    $this->actingAs($this->manager)->patch('/rooms/999', roomForm())->assertRedirect('/rooms');
    $this->get('/rooms/999')->assertNotFound();
});

it('deletes a room', function () {
    $room = Room::factory()->for($this->building)->create(['code' => 'GH 1.01']);

    $this->actingAs($this->manager)->delete("/rooms/{$room->id}")->assertRedirect('/rooms');

    expect(Room::count())->toBe(0)
        ->and(Activity::where('event', 'deleted')->sole()->properties['name'])->toBe('GH 1.01');
});

it('closes a room for a while and opens it again', function () {
    $this->travelTo('2026-12-19 10:00');
    $room = Room::factory()->for($this->building)->create();
    $room->blocks()->create(['starts_at' => '2026-12-01 07:00', 'ends_at' => '2026-12-02 07:00', 'reason' => 'Sudah lewat']);

    $this->actingAs($this->manager)->post("/rooms/{$room->id}/blocks", [
        'starts_at' => '2026-12-21T07:00',
        'ends_at' => '2026-12-22T17:30',
        'reason' => 'Pengecatan',
    ])->assertRedirect("/rooms/{$room->id}")->assertSessionHasNoErrors();

    $this->actingAs($this->student)->get("/rooms/{$room->id}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('room.blocks', 1)
        ->where('room.blocks.0.starts_at', '2026-12-21T07:00:00+07:00')
        ->where('room.blocks.0.reason', 'Pengecatan'));
    expect(json_encode(Activity::latest('id')->first()->attribute_changes))->toContain('2026-12-21')->not->toContain('Pengecatan');

    $block = $room->blocks()->where('reason', 'Pengecatan')->sole();
    $this->delete("/rooms/{$room->id}/blocks/{$block->id}")->assertForbidden();
    $other = Room::factory()->create();
    $this->actingAs($this->manager)->delete("/rooms/{$other->id}/blocks/{$block->id}")->assertNotFound();
    $this->delete("/rooms/{$room->id}/blocks/{$block->id}")->assertRedirect("/rooms/{$room->id}");
    expect($room->blocks()->count())->toBe(1);
});

it('refuses to close a room for a time that makes no sense', function (string $start, string $end, string $field) {
    $this->travelTo('2026-12-19 10:00');
    $room = Room::factory()->for($this->building)->create();

    $this->actingAs($this->manager)
        ->post("/rooms/{$room->id}/blocks", ['starts_at' => $start, 'ends_at' => $end, 'reason' => 'Pengecatan'])
        ->assertSessionHasErrors($field);
    expect($room->blocks()->count())->toBe(0);
})->with([
    'it ends before it starts' => ['2026-12-22T07:00', '2026-12-21T07:00', 'ends_at'],
    'it is over already' => ['2026-12-18T07:00', '2026-12-19T09:00', 'ends_at'],
    'it has no start' => ['', '2026-12-21T07:00', 'starts_at'],
]);
