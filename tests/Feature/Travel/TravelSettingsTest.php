<?php

use App\Enums\Role;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Travel\Models\TravelRoute;
use App\Travel\Models\TravelSettings;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo('2026-12-24 10:30:00');
    // The migration that adds them may have run a moment ago.
    TravelSettings::query()->update(['updated_at' => now()->subMonth()]);
    $this->actingAs(User::factory()->withRole(Role::Scheduler)->create(['name' => 'Penjadwal Contoh']));
});

/**
 * Sends the form as browsers do: every number is a text, and what is null
 * here is left out, like checkboxes that nobody ticked.
 *
 * @param  array<string, mixed>  $values
 */
function saveSettings(array $values = []): TestResponse
{
    return test()->put('/travel/settings', array_filter([
        'walk_kmh' => '4',
        'pickup_minutes' => '5',
        'same_zone_minutes' => '3',
        'buffer_within' => '2',
        'buffer_between' => '5',
        'peak_minutes_per_km' => '1.5',
        'peak_days' => ['1', '2', '3', '4', '5'],
        'peak_periods' => [['from' => '06:30', 'until' => '08:30'], ['from' => '15:30', 'until' => '18:30']],
        'version' => TravelSettings::current()->updated_at->toJSON(),
        ...$values,
    ], fn (mixed $value): bool => $value !== null));
}

it('uses changed settings for all minutes at once', function () {
    $here = Zone::factory()->for(Campus::factory()->create(['sort_order' => 1]))->create();
    $there = Zone::factory()->for(Campus::factory()->create(['sort_order' => 2]))->create();
    TravelRoute::factory()->ride(minutes: 40, kilometres: 12)->create(['from_zone_id' => $here->id, 'to_zone_id' => $there->id]);
    TravelRoute::factory()->create(['from_zone_id' => $there->id, 'to_zone_id' => $here->id]);

    $minutes = function (): array {
        $tables = $this->get('/travel')->inertiaProps('tables.0');

        return array_map(fn (string $name): array => array_map(
            fn (array $row): array => array_column($row, 0),
            $tables[$name],
        ), ['normal', 'peak']);
    };
    $remembered = fn (): array => array_keys($this->get('/travel', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => $this->get('/travel')->inertiaPage()['version'],
    ])->json('onceProps'));

    expect($minutes())->toBe([[[5, 56], [14, 5]], [[5, 74], [14, 5]]]);
    $before = $remembered();

    saveSettings([
        'walk_kmh' => '6', 'pickup_minutes' => '8', 'same_zone_minutes' => '6',
        'buffer_within' => '4', 'buffer_between' => '10', 'peak_minutes_per_km' => '2',
    ])->assertRedirect('/travel')->assertSessionHasNoErrors();

    // To the other campus 2 + 8 + 40 + 2 minutes and 10 extra, and in peak
    // hours 24 more for 12 km. Back on foot 6 minutes and 10 extra.
    expect($minutes())->toBe([[[10, 62], [16, 10]], [[10, 86], [16, 10]]])
        ->and($this->get("/travel/{$here->id}/{$there->id}")->inertiaProps('gap.peak.minutes'))->toBe(86)
        // Browsers that remember the table have to ask for it again.
        ->and($before)->toHaveCount(2)
        ->and(array_intersect($remembered(), $before))->toBe([]);
});

it('puts days and peak hours in order', function () {
    saveSettings([
        'peak_days' => ['6', '1'],
        'peak_periods' => [['from' => '15:00', 'until' => '18:00'], ['until' => '09:00', 'from' => '07:00']],
    ])->assertSessionHasNoErrors();

    expect($this->get('/travel')->inertiaProps('peak_hours'))->toBe([
        'peak_days' => [1, 6],
        'peak_periods' => [['from' => '07:00', 'until' => '09:00'], ['from' => '15:00', 'until' => '18:00']],
    ]);
});

it('allows no peak hours at all', function (string $field) {
    saveSettings([$field => null])->assertSessionHasNoErrors();

    expect($this->get('/travel')->inertiaProps("peak_hours.{$field}"))->toBe([]);
})->with(['peak_days', 'peak_periods']);

it('refuses settings that cannot be right', function (array $values, ?string $field = null) {
    saveSettings($values)->assertSessionHasErrors($field ?? array_keys($values));

    expect(TravelSettings::current()->updated_at->equalTo(now()))->toBeFalse();
})->with([
    'nothing' => [['walk_kmh' => '']],
    'standing still' => [['walk_kmh' => '0']],
    'running' => [['walk_kmh' => '12']],
    'more precise than what is kept' => [['walk_kmh' => '4.25']],
    'less than no time' => [['pickup_minutes' => '-1']],
    'half a minute' => [['buffer_within' => '2.5']],
    'more than an hour' => [['buffer_between' => '61']],
    'more than an hour for another room' => [['same_zone_minutes' => '61']],
    'faster in peak hours' => [['peak_minutes_per_km' => '-1']],
    'an eighth day' => [['peak_days' => ['8']], 'peak_days.0'],
    'the same day twice' => [['peak_days' => ['1', '1']], 'peak_days.0'],
    'days that are no list' => [['peak_days' => 'Senin']],
    'peak hours that are no list' => [['peak_periods' => '06:30']],
    'peak hours without an end' => [['peak_periods' => [['from' => '06:30', 'until' => '']]], 'peak_periods.0.until'],
    'a time that does not exist' => [['peak_periods' => [['from' => '06:75', 'until' => '08:30']]], 'peak_periods.0.from'],
    'more peak hours than anyone needs' => [['peak_periods' => array_fill(0, 11, ['from' => '06:30', 'until' => '08:30'])]],
]);

it('wants peak hours to start before they end', function (string $until) {
    saveSettings(['peak_periods' => [['from' => '06:30', 'until' => '08:30'], ['from' => '15:30', 'until' => $until]]])
        ->assertSessionHasErrors(['peak_periods.1.until' => 'Jam selesai harus setelah jam mulai.']);
})->with(['15:29', '15:30', '00:00']);

it('refuses settings when someone else was first', function () {
    $seen = $this->get('/travel/settings')->assertOk()->inertiaProps('settings.version');
    saveSettings(['walk_kmh' => '5', 'version' => $seen])->assertSessionHasNoErrors();

    saveSettings(['walk_kmh' => '6', 'version' => $seen])->assertSessionHasErrors('version');
    saveSettings(['walk_kmh' => '6', 'version' => null])->assertSessionHasErrors('version');

    expect(TravelSettings::current()->walk_kmh)->toBe(5.0);
});

it('shows the current settings in the form', function () {
    expect($this->get('/travel/settings')->inertiaProps('settings'))->toMatchArray([
        'walk_kmh' => 4,
        'pickup_minutes' => 5,
        'same_zone_minutes' => 3,
        'buffer_within' => 2,
        'buffer_between' => 5,
        'peak_minutes_per_km' => 1.5,
        'peak_days' => [1, 2, 3, 4, 5],
        'peak_periods' => [['from' => '06:30', 'until' => '08:30'], ['from' => '15:30', 'until' => '18:30']],
    ])->not->toHaveKeys(['id', 'created_at', 'updated_at']);
});

it('keeps what changed in the log, and nothing else', function () {
    saveSettings();
    expect(Activity::exists())->toBeFalse();

    $periods = [['from' => '06:30', 'until' => '08:30'], ['from' => '11:30', 'until' => '13:00']];
    saveSettings(['walk_kmh' => '4.5', 'peak_days' => ['1', '2', '3', '4', '5', '6'], 'peak_periods' => $periods]);

    $entry = $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create())
        ->get('/change-log?kind=travel_settings')
        ->inertiaProps('entries.data');

    expect($entry)->toHaveCount(1)
        ->and($entry[0])->toMatchArray(['kind' => 'travel_settings', 'name' => null, 'event' => 'updated', 'by' => ['name' => 'Penjadwal Contoh']])
        ->and(array_column($entry[0]['changes'], null, 'field'))->toEqual([
            'walk_kmh' => ['field' => 'walk_kmh', 'old' => 4, 'new' => 4.5],
            'peak_days' => ['field' => 'peak_days', 'old' => [1, 2, 3, 4, 5], 'new' => [1, 2, 3, 4, 5, 6]],
            'peak_periods' => ['field' => 'peak_periods', 'old' => [$periods[0], ['from' => '15:30', 'until' => '18:30']], 'new' => $periods],
        ]);
});

it('only lets schedulers and super admins change settings', function (?Role $role) {
    $this->actingAs($role ? User::factory()->withRole($role)->create() : User::factory()->create());

    $this->get('/travel/settings')->assertForbidden();
    saveSettings()->assertForbidden();
})->with([null, Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager]);

it('names the settings in errors in both languages', function (string $locale, string $message) {
    $this->actingAs(User::factory()->withRole(Role::Scheduler)->create(['locale' => $locale]));

    saveSettings(['walk_kmh' => '12'])->assertSessionHasErrors(['walk_kmh' => $message]);
})->with([
    ['id', 'Kecepatan jalan kaki harus antara 1 dan 7.'],
    ['en', 'The walking speed field must be between 1 and 7.'],
]);
