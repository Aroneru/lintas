<?php

use App\Academic\Calendar;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Enums\Role;
use App\Models\User;
use App\Scheduling\Models\Schedule;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->actingAs(User::factory()->withRole(Role::Scheduler)->create());
});

/** The odd semester of 2026/2027, as the form sends it. */
const ODD_SEMESTER = [
    'name' => 'Gasal 2026/2027', 'starts_on' => '2026-08-18', 'midterm_from' => '2026-10-07', 'midterm_until' => '2026-10-20',
    'finals_from' => '2026-12-09', 'finals_until' => '2026-12-22',
    'holidays' => [['date' => '2026-08-25', 'name' => 'Maulid Nabi', 'replaced_on' => '2026-10-06']],
];

/** @param  array<string, mixed>  $values */
function addTerm(array $values = []): TestResponse
{
    return test()->from('/terms/create')->post('/terms', [...ODD_SEMESTER, ...$values]);
}

/** @return array<string, mixed> What the form shows, with the names under which it sends it */
function termInForm(Term $term): array
{
    return test()->get("/terms/{$term->id}/edit")->assertOk()->inertiaProps('term');
}

/** @param  array<string, mixed>  $values  What someone changes in the form */
function changeTerm(Term $term, array $values = []): TestResponse
{
    return test()->from("/terms/{$term->id}/edit")->put("/terms/{$term->id}", [...termInForm($term), ...$values]);
}

it('is for schedulers and super admins', function (Role $role, bool $may) {
    $term = Term::factory()->create();
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/terms')->assertStatus($may ? 200 : 403);
    $this->get('/terms/create')->assertStatus($may ? 200 : 403);
    $this->post('/terms')->assertStatus($may ? 302 : 403);
    $this->get("/terms/{$term->id}/edit")->assertStatus($may ? 200 : 403);
    $this->put("/terms/{$term->id}")->assertStatus($may ? 302 : 403);
    $this->delete("/terms/{$term->id}")->assertStatus($may ? 302 : 403);
})->with([
    [Role::Student, false],
    [Role::Lecturer, false],
    [Role::DepartmentAdmin, false],
    [Role::RoomManager, false],
    [Role::Scheduler, true],
    [Role::SuperAdmin, true],
]);

it('lists the newest semester first, with its schedules', function () {
    $older = Term::factory()->create(['name' => 'Gasal 2025/2026', 'starts_on' => '2025-08-18']);
    $newer = Term::factory()->create(['name' => 'Gasal 2026/2027']);
    Schedule::factory()->for($newer)->count(2)->create();

    expect($this->get('/terms')->assertOk()->inertiaProps('terms'))->toBe([
        ['id' => $newer->id, 'name' => 'Gasal 2026/2027', 'starts_on' => '2026-08-18', 'midterm_from' => '2026-10-07', 'midterm_until' => '2026-10-20', 'finals_from' => '2026-12-09', 'finals_until' => '2026-12-22', 'schedules' => 2],
        ['id' => $older->id, 'name' => 'Gasal 2025/2026', 'starts_on' => '2025-08-18', 'midterm_from' => '2026-10-07', 'midterm_until' => '2026-10-20', 'finals_from' => '2026-12-09', 'finals_until' => '2026-12-22', 'schedules' => 0],
    ]);
});

it('adds a semester with its holidays', function () {
    addTerm(['holidays' => [
        4 => ['date' => '2026-12-08', 'name' => ' Libur ', 'replaced_on' => ''],
        5 => ['date' => '', 'name' => '', 'replaced_on' => ''],
        9 => ['date' => '2026-08-25', 'name' => 'Maulid Nabi', 'replaced_on' => '2026-10-06'],
        // The Monday of the first week, in which classes only start on Tuesday.
        12 => ['date' => '2026-08-17', 'name' => 'Hari Kemerdekaan', 'replaced_on' => '2026-10-05'],
    ]])->assertSessionHasNoErrors()->assertRedirect('/terms')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Semester Gasal 2026/2027 ditambahkan']);

    $term = Term::sole();
    expect($term->holidays->map->label()->all())->toBe(['2026-08-17 Hari Kemerdekaan → 2026-10-05', '2026-08-25 Maulid Nabi → 2026-10-06', '2026-12-08 Libur'])
        // Tuesday's classes of the holiday meet on the day that makes up for it.
        ->and(Calendar::for($term)->classesOn($term->starts_on->setDate(2026, 10, 6)))->toBe(['week' => 7, 'weekday' => 2])
        ->and(Activity::sole()->only(['event', 'subject_type']))->toBe(['event' => 'created', 'subject_type' => 'term']);
});

it('refuses a semester that cannot be right', function (array $values, ?string $field = null, ?string $message = null) {
    Term::factory()->create(['name' => 'Genap 2026/2027']);
    $field ??= array_key_first($values);

    addTerm($values)->assertRedirect('/terms/create')->assertSessionHasErrors($message === null ? $field : [$field => $message]);

    expect(Term::count())->toBe(1);
})->with([
    'without a name' => [['name' => '']],
    'with a name that is taken' => [['name' => 'genap 2026/2027'], 'name', 'Semester ini sudah ada.'],
    'without a date' => [['midterm_from' => '']],
    'with a date that does not exist' => [['finals_from' => '2026-02-30']],
    'with midterm exams before the classes' => [['midterm_from' => '2026-08-18'], 'midterm_from', 'Awal UTS harus setelah hari pertama kuliah.'],
    'with midterm exams that end before they start' => [['midterm_until' => '2026-10-06'], 'midterm_until', 'Akhir UTS harus pada atau setelah awal UTS.'],
    'with final exams during the midterm exams' => [['finals_from' => '2026-10-20'], 'finals_from', 'Awal UAS harus setelah akhir UTS.'],
    'with final exams that end before they start' => [['finals_until' => '2026-12-08'], 'finals_until', 'Akhir UAS harus pada atau setelah awal UAS.'],
    'with a holiday a week before the first classes' => [['holidays' => [['date' => '2026-08-16', 'name' => 'Libur', 'replaced_on' => '']]], 'holidays.0.date'],
    'with a holiday in another year' => [['holidays' => [['date' => '2027-08-25', 'name' => 'Maulid Nabi', 'replaced_on' => '']]], 'holidays.0.date', 'Tanggal ini di luar semester.'],
    'with a holiday without a name' => [['holidays' => [['date' => '2026-08-25', 'name' => '', 'replaced_on' => '']]], 'holidays.0.name'],
    'with the same holiday twice' => [['holidays' => array_fill(0, 2, ['date' => '2026-08-25', 'name' => 'Maulid Nabi', 'replaced_on' => ''])], 'holidays.1.date', 'Tanggal ini sudah ada di daftar.'],
    'with two holidays that are made up for on one day' => [
        ['holidays' => [
            ['date' => '2026-08-25', 'name' => 'Maulid Nabi', 'replaced_on' => '2026-10-06'],
            ['date' => '2026-08-26', 'name' => 'Libur', 'replaced_on' => '2026-10-06'],
        ]], 'holidays.1.replaced_on', 'Tanggal ini sudah ada di daftar.',
    ],
    'with a holiday that is made up for on a holiday' => [
        ['holidays' => [
            ['date' => '2026-08-25', 'name' => 'Maulid Nabi', 'replaced_on' => '2026-08-26'],
            ['date' => '2026-08-26', 'name' => 'Libur', 'replaced_on' => ''],
        ]], 'holidays.0.replaced_on', 'Hari ini juga libur.',
    ],
]);

it('shows what is there, and changes nothing when someone saves just that', function () {
    addTerm();
    $term = Term::sole();
    Activity::query()->delete();
    $before = $term->recordedValues();

    expect(termInForm($term))->toMatchArray(ODD_SEMESTER);
    changeTerm($term)->assertSessionHasNoErrors()->assertRedirect('/terms')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Semester Gasal 2026/2027 tersimpan']);

    expect(Term::sole()->recordedValues())->toBe($before)->and(Activity::count())->toBe(0);
});

it('writes down what is different', function () {
    addTerm();
    Activity::query()->delete();

    changeTerm(Term::sole(), ['finals_until' => '2026-12-23', 'holidays' => []])->assertSessionHasNoErrors();

    expect(Activity::sole()->attribute_changes->all())->toEqual([
        'old' => ['finals_until' => '2026-12-22', 'holidays' => ['2026-08-25 Maulid Nabi → 2026-10-06']],
        'attributes' => ['finals_until' => '2026-12-23', 'holidays' => []],
    ]);
});

it('never overwrites a change that this person has not seen, also if only a holiday changed', function () {
    addTerm();
    $seen = termInForm(Term::sole());
    $this->travel(1)->minutes();
    changeTerm(Term::sole(), ['holidays' => []])->assertSessionHasNoErrors();

    $this->put('/terms/'.Term::sole()->id, $seen)->assertSessionHasErrors(['version' => __('common.changed_meanwhile')]);

    expect(Term::sole()->holidays)->toHaveCount(0);
});

it('only deletes a semester without schedules', function () {
    $term = Term::factory()->create(['name' => 'Gasal 2026/2027']);
    StudentGroup::factory()->for($term)->create();
    $schedule = Schedule::factory()->for($term)->create();

    $this->delete("/terms/{$term->id}")->assertSessionHasErrors(['term' => 'Semester ini masih punya 1 jadwal. Hapus jadwalnya dulu.']);
    expect($term->fresh())->not->toBeNull();

    $schedule->delete();
    $this->delete("/terms/{$term->id}")->assertRedirect('/terms')
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Semester Gasal 2026/2027 dihapus']);
    expect(Term::count())->toBe(0)->and(StudentGroup::count())->toBe(0)->and(Activity::sole()->event)->toBe('deleted');
});

it('goes to the list when someone else just deleted the semester', function (string $method, string $path) {
    $this->call($method, "/terms/999999{$path}")->assertRedirect('/terms')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Data ini sudah dihapus orang lain.']);
})->with([['GET', '/edit'], ['PUT', ''], ['DELETE', '']]);
