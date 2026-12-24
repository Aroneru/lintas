<?php

use App\Enums\Role;
use App\Gis\Enums\Region;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Travel\Enums\Mode;
use App\Travel\Models\TravelOverride;
use App\Travel\Models\TravelRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo('2026-12-24 10:30:00');

    $this->from = Zone::factory()->for(Campus::factory()->create(['name' => 'Kampus IPB Satu']))->create(['code' => 'FEM']);
    $this->to = Zone::factory()->for(Campus::factory()->create(['name' => 'Kampus IPB Dua']))->create(['code' => Zone::WHOLE_CAMPUS]);
    $this->pair = "/travel/{$this->from->id}/{$this->to->id}";

    $this->scheduler = User::factory()->withRole(Role::Scheduler)->create(['name' => 'Penjadwal Contoh']);
    $this->actingAs($this->scheduler);
});

/** @param  array<string, mixed>  $values */
function enterRun(array $values = []): TestResponse
{
    return test()->post(test()->pair.'/runs', [
        'mode' => 'ojol', 'started_at' => '2026-12-24T07:05', 'minutes' => 23, 'note' => 'Hujan deras', ...$values,
    ]);
}

/** @param  array<string, mixed>  $values */
function enterOverride(array $values = [], string $mode = 'ojol'): TestResponse
{
    return test()->put(test()->pair."/overrides/{$mode}", [
        'minutes' => 20, 'peak_minutes' => 30, 'reason' => 'Jembatan ditutup', ...$values,
    ]);
}

it('saves how long a trip took, and who entered it', function () {
    enterRun()->assertRedirect()->assertSessionHasNoErrors();

    $run = TravelRun::sole();
    expect($run->only(['from_zone_id', 'to_zone_id', 'mode', 'minutes', 'note', 'user_id']))->toBe([
        'from_zone_id' => $this->from->id,
        'to_zone_id' => $this->to->id,
        'mode' => Mode::Ojol,
        'minutes' => 23,
        'note' => 'Hujan deras',
        'user_id' => $this->scheduler->id,
    ])->and($run->started_at->toIso8601String())->toBe('2026-12-24T07:05:00+07:00');
});

it('refuses a measurement that cannot be right', function (array $values) {
    enterRun($values)->assertSessionHasErrors(array_keys($values));

    expect(TravelRun::exists())->toBeFalse();
})->with([
    'no minutes' => [['minutes' => '']],
    'no time at all' => [['minutes' => 0]],
    'more than five hours' => [['minutes' => 301]],
    'half a minute' => [['minutes' => '12.5']],
    'an unknown way to travel' => [['mode' => 'helikopter']],
    'no start' => [['started_at' => '']],
    'a start later than now' => [['started_at' => '2026-12-24T10:31']],
    'a typing mistake in the year' => [['started_at' => '0026-12-24T07:05']],
    'a very long note' => [['note' => str_repeat('a', 201)]],
]);

it('accepts the shortest and the longest trip, and no note', function (int $minutes) {
    enterRun(['minutes' => $minutes, 'started_at' => '2026-12-24T10:30', 'note' => ''])->assertSessionHasNoErrors();

    expect(TravelRun::sole()->minutes)->toBe($minutes);
})->with([1, 300]);

it('sets a time by hand, with the reason and who did it', function () {
    enterOverride()->assertRedirect()->assertSessionHasNoErrors();

    expect(TravelOverride::sole()->only(['from_zone_id', 'to_zone_id', 'mode', 'minutes', 'peak_minutes', 'reason', 'user_id']))->toBe([
        'from_zone_id' => $this->from->id,
        'to_zone_id' => $this->to->id,
        'mode' => Mode::Ojol,
        'minutes' => 20,
        'peak_minutes' => 30,
        'reason' => 'Jembatan ditutup',
        'user_id' => $this->scheduler->id,
    ]);
});

it('refuses a manual time that cannot be right', function (array $values, string $mode = 'ojol') {
    enterOverride($values, $mode)->assertSessionHasErrors(array_keys($values));

    expect(TravelOverride::exists())->toBeFalse();
})->with([
    'no reason' => [['reason' => '  ']],
    'no minutes' => [['minutes' => '']],
    'no time at all' => [['minutes' => 0]],
    'more than five hours' => [['peak_minutes' => 301]],
    'faster in peak hours' => [['peak_minutes' => 19]],
    // Traffic doesn't make a walk longer.
    'a walk in peak hours' => [['peak_minutes' => 30], 'walk'],
]);

it('needs no minutes for peak hours', function (?int $minutes, string $mode) {
    enterOverride(['peak_minutes' => $minutes], $mode)->assertSessionHasNoErrors();

    expect(TravelOverride::sole()->peak_minutes)->toBe($minutes);
})->with([[null, 'ojol'], [20, 'ojol'], [null, 'walk']]);

it('replaces the manual time of the same way, and leaves the others alone', function () {
    enterOverride();
    enterOverride(['minutes' => 25], 'car');
    $version = TravelOverride::firstWhere('mode', 'ojol')->updated_at->toJSON();
    $second = User::factory()->withRole(Role::SuperAdmin)->create();

    $this->travel(5)->minutes();
    $this->actingAs($second);
    enterOverride(['minutes' => 22, 'version' => $version])->assertSessionHasNoErrors();

    expect(TravelOverride::orderBy('id')->get(['mode', 'minutes', 'user_id'])->toArray())->toBe([
        ['mode' => 'ojol', 'minutes' => 22, 'user_id' => $second->id],
        ['mode' => 'car', 'minutes' => 25, 'user_id' => $this->scheduler->id],
    ]);
});

it('accepts the version that the page shows', function () {
    enterOverride();
    $version = $this->get($this->pair)->inertiaProps('entered.overrides.0.updated_at');

    enterOverride(['minutes' => 22, 'version' => $version])->assertSessionHasNoErrors();

    expect(TravelOverride::sole()->minutes)->toBe(22);
});

it('does not take over a time when someone saves it without a change', function () {
    enterOverride();
    $before = TravelOverride::sole();

    $this->travel(5)->minutes();
    $this->actingAs(User::factory()->withRole(Role::Scheduler)->create());
    enterOverride(['version' => $before->updated_at->toJSON()])->assertSessionHasNoErrors();

    expect(TravelOverride::sole()->toArray())->toBe($before->toArray());
});

it('refuses a manual time when someone else was first', function () {
    $changed = ['version' => 'Orang lain baru saja mengubah data ini, jadi perubahan Anda belum disimpan. Muat data terbaru, lalu ulangi.'];
    enterOverride();
    $version = TravelOverride::sole()->updated_at;

    // Someone who saw no manual time yet, and someone who saw an older one.
    enterOverride(['minutes' => 25])->assertSessionHasErrors($changed);
    enterOverride(['minutes' => 25, 'version' => $version->subMinute()->toJSON()])->assertSessionHasErrors($changed);
    expect(TravelOverride::sole()->minutes)->toBe(20);

    // Someone who wants to change a time that is gone.
    TravelOverride::query()->delete();
    enterOverride(['version' => $version->toJSON()])->assertSessionHasErrors(['version' => 'Data ini sudah dihapus orang lain.']);
    expect(TravelOverride::exists())->toBeFalse();
});

it('says so when two people set the same time at the same moment', function () {
    TravelOverride::creating(function (TravelOverride $override): void {
        DB::table('travel_overrides')->insert($override->getAttributes());
    });

    enterOverride()->assertSessionHasErrors('version');
});

it('removes measurements and manual times, once', function () {
    enterRun();
    enterOverride();
    $addresses = ['/travel/runs/'.TravelRun::sole()->id, '/travel/overrides/'.TravelOverride::sole()->id];

    foreach ($addresses as $address) {
        $this->from($this->pair)->delete($address)->assertRedirect($this->pair)->assertSessionHasNoErrors();
        $this->from($this->pair)->delete($address)->assertRedirect($this->pair)
            ->assertSessionHasErrors(['version' => 'Data ini sudah dihapus orang lain.']);
    }

    expect(TravelRun::exists())->toBeFalse()->and(TravelOverride::exists())->toBeFalse();
});

it('only lets schedulers and super admins enter times', function (?Role $role) {
    $run = TravelRun::factory()->create();
    $override = TravelOverride::factory()->create();
    $this->actingAs($role ? User::factory()->withRole($role)->create() : User::factory()->create());

    enterRun()->assertForbidden();
    enterOverride()->assertForbidden();
    $this->delete("/travel/runs/{$run->id}")->assertForbidden();
    $this->delete("/travel/overrides/{$override->id}")->assertForbidden();
})->with([null, Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager]);

it('has no times between regions, or from a zone to itself', function () {
    $far = Zone::factory()->for(Campus::factory()->create(['region' => Region::Sukabumi]))->create();

    foreach ([$far, $this->from] as $zone) {
        $this->pair = "/travel/{$this->from->id}/{$zone->id}";
        enterRun()->assertNotFound();
        enterOverride()->assertNotFound();
    }
});

it('keeps every change in the log, but not the notes and reasons', function () {
    enterRun();
    enterOverride();
    enterOverride(['peak_minutes' => null, 'reason' => 'Jembatan sudah dibuka', 'version' => TravelOverride::sole()->updated_at->toJSON()]);
    $this->delete('/travel/runs/'.TravelRun::sole()->id);
    $this->delete('/travel/overrides/'.TravelOverride::sole()->id);

    $run = ['minutes' => 23, 'started_at' => '2026-12-24T07:05:00+07:00'];
    $entries = Activity::orderBy('id')->get();

    expect($entries->map(fn (Activity $entry): array => [$entry->subject_type, $entry->event, $entry->attribute_changes->toArray()])->all())->toBe([
        ['travel_run', 'created', ['attributes' => $run]],
        ['travel_override', 'created', ['attributes' => ['minutes' => 20, 'peak_minutes' => 30]]],
        ['travel_override', 'updated', ['old' => ['peak_minutes' => 30], 'attributes' => ['peak_minutes' => null]]],
        ['travel_run', 'deleted', ['old' => $run]],
        ['travel_override', 'deleted', ['old' => ['minutes' => 20]]],
    ])
        ->and($entries->map(fn (Activity $entry): array => $entry->properties->toArray())->unique()->all())
        ->toBe([['name' => 'Satu FEM → Dua', 'mode' => 'ojol']])
        ->and($entries->pluck('causer_id')->unique()->all())->toBe([$this->scheduler->id])
        ->and($entries->toJson())->not->toContain('Hujan', 'Jembatan');
});

it('logs only what changed, also when the numbers come from a form', function () {
    enterOverride(['minutes' => '20', 'peak_minutes' => '30']);
    enterOverride(['minutes' => '20', 'peak_minutes' => '35', 'version' => TravelOverride::sole()->updated_at->toJSON()]);

    expect(Activity::orderBy('id')->get()->last()->attribute_changes->toArray())
        ->toBe(['old' => ['peak_minutes' => 30], 'attributes' => ['peak_minutes' => 35]]);
});

it('shows changes in the log together with the way to travel', function () {
    enterOverride();

    $entry = $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create())
        ->get('/change-log?kind=travel_override')
        ->assertOk()
        ->inertiaProps('entries.data.0');

    expect($entry)->toMatchArray([
        'kind' => 'travel_override',
        'name' => 'Satu FEM → Dua',
        'mode' => 'ojol',
        'event' => 'created',
        'by' => ['name' => 'Penjadwal Contoh'],
    ]);
});

it('keeps the times of a deleted account, without the name', function () {
    enterRun();
    enterOverride();
    $this->scheduler->delete();

    expect(TravelRun::sole()->user_id)->toBeNull()
        ->and(TravelOverride::sole()->user_id)->toBeNull();
});

it('does not delete a zone that people entered times for', function () {
    foreach ([$this->from, $this->to] as $zone) {
        // The last zone of a campus stays anyway.
        Zone::factory()->for($zone->campus)->create();
    }
    enterRun();
    enterOverride();

    foreach ([$this->from, $this->to] as $zone) {
        $this->delete("/map/zones/{$zone->id}")
            ->assertSessionHasErrors(['zone' => 'Masih ada 2 waktu tempuh dari atau ke zona ini yang dimasukkan orang. Hapus dulu waktu itu.']);
    }

    TravelRun::query()->delete();
    TravelOverride::query()->delete();
    $this->delete("/map/zones/{$this->from->id}")->assertSessionHasNoErrors();
});
