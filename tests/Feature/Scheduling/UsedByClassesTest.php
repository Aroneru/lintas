<?php

use App\Academic\Models\Room;
use App\Enums\Role;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    $this->world = new World;
    $this->actingAs(User::factory()->withRole(Role::RoomManager)->create());
});

it('says which schedules still need a room', function () {
    $this->world->class();
    $this->world->class(['day' => 2]);
    ClassSession::factory()->for(Schedule::factory()->create(['name' => 'Rancangan 2']))->create(['room_id' => $this->world->here->id]);

    $this->delete("/rooms/{$this->world->here->id}")
        ->assertSessionHasErrors(['room' => 'Masih dipakai 3 kelas di jadwal Contoh dan Rancangan 2. Pindahkan kelasnya dulu.']);
    expect(Room::find($this->world->here->id))->not->toBeNull()
        ->and(Activity::count())->toBe(0);

    ClassSession::query()->delete();
    $this->delete("/rooms/{$this->world->here->id}")->assertRedirect('/rooms')->assertSessionHasNoErrors();
});

it('says the same about a zone with classes in the field', function () {
    $farm = Zone::factory()->for($this->world->cilibende->campus)->create(['code' => 'KEBUN']);
    $this->world->class(['room_id' => null, 'zone_id' => $farm->id, 'delivery' => 'field']);

    $this->delete("/map/zones/{$farm->id}")
        ->assertSessionHasErrors(['zone' => 'Masih dipakai 1 kelas di jadwal Contoh. Pindahkan kelasnya dulu.']);
    expect($farm->fresh())->not->toBeNull();
});
