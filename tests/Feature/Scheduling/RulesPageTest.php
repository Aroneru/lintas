<?php

use App\Enums\Role;
use App\Models\User;
use App\Scheduling\Models\ScheduleRules;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    // The migration that adds them may have run a moment ago.
    ScheduleRules::query()->update(['updated_at' => now()->subMonth()]);
    $this->actingAs(User::factory()->withRole(Role::Scheduler)->create());
});

/** @return array<string, mixed> What the form shows, with the names under which it sends it */
function rulesInForm(): array
{
    return test()->get('/rules')->assertOk()->inertiaProps('rules');
}

/** @param  array<string, mixed>  $values  What someone changes in the form */
function changeRules(array $values = []): TestResponse
{
    return test()->from('/rules')->put('/rules', [...rulesInForm(), ...$values]);
}

it('is for schedulers and super admins', function (Role $role, bool $may) {
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/rules')->assertStatus($may ? 200 : 403);
    $this->put('/rules')->assertStatus($may ? 302 : 403);
})->with([
    [Role::Student, false],
    [Role::Lecturer, false],
    [Role::DepartmentAdmin, false],
    [Role::RoomManager, false],
    [Role::Scheduler, true],
    [Role::SuperAdmin, true],
]);

it('shows the rules, and changes nothing when someone saves just that', function () {
    $before = ScheduleRules::current()->values();

    expect(rulesInForm())->toMatchArray($before);
    changeRules()->assertSessionHasNoErrors()->assertRedirect('/rules')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Aturan tersimpan']);

    expect(ScheduleRules::current()->values())->toBe($before)->and(Activity::count())->toBe(0);
});

it('lets classes meet at noon when only the Friday prayer is a break', function () {
    $world = new World;
    $world->class(['start' => '11:00']);
    $world->class(['start' => '11:00', 'day' => 5]);
    expect($world->check()->refresh()->summary['rules'])->toBe(['BREAK_TIME' => 2]);

    // Browsers leave out a checkbox that nobody ticked.
    [$lunch, $prayer] = rulesInForm()['breaks'];
    unset($lunch['active']);
    changeRules(['breaks' => [$lunch, [...$prayer, 'active' => '1']]])->assertSessionHasNoErrors();

    expect($this->get("/schedules/{$world->schedule->id}")->inertiaProps('result.outdated'))->toBeTrue()
        ->and($world->check()->refresh()->summary['rules'])->toBe(['BREAK_TIME' => 1])
        // It is still there, so someone can use it again.
        ->and(array_column(ScheduleRules::current()->breaks, 'active', 'name'))->toBe(['Istirahat siang' => false, 'Salat Jumat' => true]);
});

it('saves everything else, in a fixed order, and writes down what is different', function () {
    changeRules([
        'days' => ['5', '1', '2'],
        'opens' => '08:00',
        'closes' => '20:30',
        'practical_minutes' => '120',
        'longest_walk' => '15',
        'breaks' => [['name' => ' Magrib ', 'days' => ['3', '1'], 'from' => '17:45', 'until' => '18:30', 'active' => 'on']],
    ])->assertSessionHasNoErrors();

    expect(ScheduleRules::current()->values())->toEqual([
        'days' => [1, 2, 5],
        'opens' => '08:00',
        'closes' => '20:30',
        'lecture_minutes' => 50,
        'practical_minutes' => 120,
        'recitation_minutes' => 50,
        'breaks' => [['name' => 'Magrib', 'days' => [1, 3], 'from' => '17:45', 'until' => '18:30', 'active' => true]],
        'longest_walk' => 15,
    ])
        ->and(Activity::sole()->only(['event', 'subject_type']))->toBe(['event' => 'updated', 'subject_type' => 'schedule_rules'])
        ->and(array_keys(Activity::sole()->attribute_changes['attributes']))->toEqualCanonicalizing(['days', 'opens', 'closes', 'practical_minutes', 'breaks', 'longest_walk']);
});

it('works without any break', function () {
    $values = rulesInForm();
    unset($values['breaks']);

    $this->put('/rules', $values)->assertSessionHasNoErrors();

    expect(ScheduleRules::current()->breaks)->toBe([]);
});

it('refuses rules that cannot be right', function (array $values, ?string $field = null, ?string $message = null) {
    $before = ScheduleRules::current()->values();
    $field ??= array_key_first($values);

    changeRules($values)->assertRedirect('/rules')->assertSessionHasErrors($message === null ? $field : [$field => $message]);

    expect(ScheduleRules::current()->values())->toBe($before);
})->with([
    'no days at all' => [['days' => []]],
    'an eighth day' => [['days' => ['8']], 'days.0'],
    'no start' => [['opens' => '']],
    'an end before the start' => [['closes' => '06:00'], 'closes', 'Jam selesai harus setelah jam mulai.'],
    'classes without minutes' => [['lecture_minutes' => '0']],
    'half a minute' => [['recitation_minutes' => '50.5']],
    'an endless walk' => [['longest_walk' => '1000']],
    'a break without a name' => [['breaks' => [['name' => '', 'days' => ['1'], 'from' => '12:00', 'until' => '13:00']]], 'breaks.0.name'],
    'a break on no day' => [['breaks' => [['name' => 'Istirahat', 'from' => '12:00', 'until' => '13:00']]], 'breaks.0.days'],
    'a break that ends before it starts' => [
        ['breaks' => [['name' => 'Istirahat', 'days' => ['1'], 'from' => '13:00', 'until' => '12:00']]], 'breaks.0.until', 'Jam selesai harus setelah jam mulai.',
    ],
]);

it('never overwrites a change that this person has not seen', function () {
    $seen = rulesInForm();
    changeRules(['longest_walk' => '15'])->assertSessionHasNoErrors();

    $this->put('/rules', [...$seen, 'longest_walk' => '10'])->assertSessionHasErrors(['version' => __('common.changed_meanwhile')]);

    expect(ScheduleRules::current()->longest_walk)->toBe(15);
});
