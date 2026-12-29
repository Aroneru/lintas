<?php

use App\Academic\Models\Lecturer;
use App\Academic\Models\LecturerTime;
use App\Academic\Models\Term;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    $this->world = new World;
    $this->term = $this->world->schedule->term;
    $this->term->update(['name' => 'Gasal 2026/2027']);
    $this->older = Term::factory()->create(['name' => 'Gasal 2025/2026', 'starts_on' => '2025-08-18']);
    $this->actingAs($this->scheduler = User::factory()->withRole(Role::Scheduler)->create());
});

const MONDAY_MORNING = ['day' => '1', 'from' => '08:00', 'until' => '10:00'];

/** @param  array<string, mixed>  $values */
function addLecturer(array $values = []): TestResponse
{
    return test()->from('/lecturers/create')->post('/lecturers', [
        'name' => 'Ani Contoh, M.T.', 'code' => '', 'term_id' => (string) test()->term->id, 'times' => [], ...$values,
    ]);
}

/** @return array<string, mixed> What the form shows, with the names under which it sends it */
function lecturerInForm(Lecturer $lecturer, string $query = ''): array
{
    $page = test()->get("/lecturers/{$lecturer->id}/edit{$query}")->assertOk();

    return [...$page->inertiaProps('lecturer'), 'term_id' => $page->inertiaProps('term.id')];
}

/** @param  array<string, mixed>  $values  What someone changes in the form */
function changeLecturer(Lecturer $lecturer, array $values = [], string $query = ''): TestResponse
{
    return test()->from("/lecturers/{$lecturer->id}/edit")->put("/lecturers/{$lecturer->id}", [...lecturerInForm($lecturer, $query), ...$values]);
}

/** @return list<string> Such as "1 08:00–10:00" */
function timesOf(Lecturer $lecturer, Term $term): array
{
    return $lecturer->times()->where('term_id', $term->id)->get()->map(fn (LecturerTime $time): string => "{$time->day} {$time->from}–{$time->until}")->all();
}

it('is only for people who manage schedules: nobody else has to know when a lecturer cannot come', function (Role $role) {
    $lecturer = Lecturer::factory()->create();
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/lecturers')->assertForbidden();
    $this->get('/lecturers/create')->assertForbidden();
    $this->post('/lecturers')->assertForbidden();
    $this->get("/lecturers/{$lecturer->id}/edit")->assertForbidden();
    $this->put("/lecturers/{$lecturer->id}")->assertForbidden();
    $this->delete("/lecturers/{$lecturer->id}")->assertForbidden();
    expect(Lecturer::sole()->is($lecturer))->toBeTrue();
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager, Role::SuperAdmin]);

describe('the list of lecturers', function () {
    it('has everyone by name, with their times in one semester', function () {
        $budi = Lecturer::factory()->create(['name' => 'Budi Contoh', 'code' => 'D-02']);
        $ani = Lecturer::factory()->create(['name' => 'Ani Contoh']);
        $budi->times()->create(['term_id' => $this->term->id, 'day' => 5, 'from' => '13:00', 'until' => '15:00']);
        $budi->times()->create(['term_id' => $this->term->id, 'day' => 1, 'from' => '08:00', 'until' => '10:00']);
        $budi->times()->create(['term_id' => $this->older->id, 'day' => 2, 'from' => '08:00', 'until' => '10:00']);

        $page = $this->get('/lecturers')->assertOk();

        expect($page->inertiaProps('lecturers.data'))->toBe([
            ['id' => $ani->id, 'name' => 'Ani Contoh', 'code' => null, 'times' => []],
            ['id' => $budi->id, 'name' => 'Budi Contoh', 'code' => 'D-02', 'times' => [
                ['day' => 1, 'from' => '08:00', 'until' => '10:00'],
                ['day' => 5, 'from' => '13:00', 'until' => '15:00'],
            ]],
        ])
            ->and($page->inertiaProps('filters'))->toBe(['search' => '', 'term' => $this->term->id])
            ->and($this->get("/lecturers?term={$this->older->id}")->inertiaProps('lecturers.data.1.times'))->toBe([['day' => 2, 'from' => '08:00', 'until' => '10:00']]);
    });

    it('finds someone by name or code', function (string $search) {
        Lecturer::factory()->create(['name' => 'Ani Contoh', 'code' => 'D-01']);
        Lecturer::factory()->create(['name' => 'Budi Permana', 'code' => 'D-02']);

        expect(array_column($this->get("/lecturers?search={$search}")->inertiaProps('lecturers.data'), 'name'))->toBe(['Budi Permana']);
    })->with(['permana', 'd-02']);

    it('also works without a semester', function () {
        Lecturer::factory()->create(['name' => 'Ani Contoh']);
        $this->world->schedule->delete();
        Term::query()->delete();

        expect($this->get('/lecturers')->assertOk()->inertiaProps('lecturers.data.0.times'))->toBe([]);
        $this->get('/lecturers/create')->assertOk();
        addLecturer(['name' => 'Budi Contoh', 'term_id' => ''])->assertSessionHasNoErrors();
        expect(Lecturer::count())->toBe(2);
    });
});

describe('a new lecturer', function () {
    it('is saved with the times when this person cannot teach', function () {
        addLecturer(['code' => 'D-01', 'times' => [
            2 => ['day' => '5', 'from' => '13:00', 'until' => '15:00'],
            3 => ['day' => '', 'from' => '', 'until' => ''],
            7 => MONDAY_MORNING,
        ]])->assertSessionHasNoErrors()->assertRedirect("/lecturers?term={$this->term->id}")
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Dosen Ani Contoh, M.T. ditambahkan']);

        $lecturer = Lecturer::sole();
        expect($lecturer->only(['name', 'code']))->toBe(['name' => 'Ani Contoh, M.T.', 'code' => 'D-01'])
            ->and(timesOf($lecturer, $this->term))->toBe(['1 08:00–10:00', '5 13:00–15:00'])
            // The log is kept for two years, so it doesn't say who this is.
            ->and(Activity::sole()->toJson())->not->toContain('Ani', 'D-01')
            ->and(Activity::sole()->attribute_changes['attributes']['times'])->toBe([
                ['day' => 1, 'from' => '08:00', 'until' => '10:00', 'term' => 'Gasal 2026/2027'],
                ['day' => 5, 'from' => '13:00', 'until' => '15:00', 'term' => 'Gasal 2026/2027'],
            ]);
    });

    it('is refused if it cannot be right', function (array $values, string $field, ?string $message = null) {
        Lecturer::factory()->create(['name' => 'Budi Contoh', 'code' => 'D-02']);
        Lecturer::factory()->create(['name' => 'Citra Contoh']);

        addLecturer($values)->assertRedirect('/lecturers/create')->assertSessionHasErrors($message === null ? $field : [$field => $message]);

        expect(Lecturer::count())->toBe(2)->and(Activity::count())->toBe(0);
    })->with([
        'without a name' => [['name' => ''], 'name'],
        'with a long name' => [['name' => str_repeat('a', 121)], 'name'],
        'with a sign that stands between lecturers' => [['name' => 'Ani; Budi'], 'name', 'Nama dosen tidak boleh berisi titik koma.'],
        'with a code of someone else' => [['code' => 'd-02'], 'code', 'Kode d-02 sudah dipakai Budi Contoh.'],
        'with a long code' => [['code' => str_repeat('a', 21)], 'code'],
        'with the name of someone else and no code' => [['name' => 'budi  contoh'], 'code', 'Ada dosen lain bernama budi contoh. Isi kode supaya keduanya bisa dibedakan.'],
        'with the name of someone who has no code' => [['name' => 'Citra Contoh', 'code' => 'D-03'], 'name', 'Dosen lain bernama Citra Contoh belum punya kode. Isi dulu kode dosen itu.'],
        'with a time on no day' => [['times' => [['day' => '', 'from' => '08:00', 'until' => '10:00']]], 'times.0.day'],
        'with a time that ends before it starts' => [['times' => [MONDAY_MORNING, ['day' => '2', 'from' => '10:00', 'until' => '10:00']]], 'times.1.until', 'Jam selesai harus setelah jam mulai.'],
        'with a time that does not exist' => [['times' => [['day' => '1', 'from' => '25:00', 'until' => '26:00']]], 'times.0.from'],
        'with times in no semester' => [['term_id' => '', 'times' => [MONDAY_MORNING]], 'term_id'],
    ]);

    it('can share a name if both have a code', function () {
        Lecturer::factory()->create(['name' => 'Budi Contoh', 'code' => 'D-02']);

        addLecturer(['name' => 'Budi Contoh', 'code' => 'D-03'])->assertSessionHasNoErrors();

        expect(Lecturer::count())->toBe(2);
    });
});

describe('changing a lecturer', function () {
    it('shows what is there, and changes nothing when someone saves just that', function () {
        $lecturer = Lecturer::factory()->create(['name' => 'Ani Contoh', 'code' => 'D-01']);
        $lecturer->times()->create(['term_id' => $this->term->id, 'day' => 1, 'from' => '08:00', 'until' => '10:00']);

        expect(lecturerInForm($lecturer))->toMatchArray(['name' => 'Ani Contoh', 'code' => 'D-01', 'times' => [['day' => 1, 'from' => '08:00', 'until' => '10:00']]]);
        changeLecturer($lecturer)->assertSessionHasNoErrors()->assertRedirect("/lecturers?term={$this->term->id}")
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Dosen Ani Contoh tersimpan']);

        expect(timesOf($lecturer, $this->term))->toBe(['1 08:00–10:00'])->and(Activity::count())->toBe(0);
    });

    it('only changes the times of the semester that the form is about', function () {
        $lecturer = Lecturer::factory()->create();
        $lecturer->times()->create(['term_id' => $this->term->id, 'day' => 1, 'from' => '08:00', 'until' => '10:00']);
        $lecturer->times()->create(['term_id' => $this->older->id, 'day' => 2, 'from' => '08:00', 'until' => '10:00']);

        changeLecturer($lecturer, ['times' => [['day' => '3', 'from' => '08:00', 'until' => '10:00']]], "?term={$this->older->id}")
            ->assertSessionHasNoErrors()->assertRedirect("/lecturers?term={$this->older->id}");

        expect(timesOf($lecturer, $this->term))->toBe(['1 08:00–10:00'])
            ->and(timesOf($lecturer, $this->older))->toBe(['3 08:00–10:00']);
    });

    it('makes a class at that time a problem in the next check', function () {
        $lecturer = Lecturer::factory()->create();
        $this->world->class(['start' => '09:00'], [], [$lecturer]);
        expect($this->world->check()->refresh()->summary['problems'])->toBe(0);

        changeLecturer($lecturer, ['times' => [MONDAY_MORNING]])->assertSessionHasNoErrors();

        expect($this->get("/schedules/{$this->world->schedule->id}")->inertiaProps('result.outdated'))->toBeTrue()
            ->and($this->world->check()->refresh()->summary['rules'])->toBe(['LECTURER_UNAVAILABLE' => 1]);
    });

    it('never overwrites a change that this person has not seen, also if only the times changed', function () {
        $lecturer = Lecturer::factory()->create();
        $seen = lecturerInForm($lecturer);
        $this->travel(1)->minutes();
        changeLecturer($lecturer, ['times' => [MONDAY_MORNING]])->assertSessionHasNoErrors();

        $this->put("/lecturers/{$lecturer->id}", $seen)->assertSessionHasErrors(['version' => __('common.changed_meanwhile')]);
        expect(timesOf($lecturer, $this->term))->toBe(['1 08:00–10:00']);
    });

    it('keeps the code as long as someone else has the same name', function () {
        Lecturer::factory()->create(['name' => 'Budi Contoh', 'code' => 'D-02']);
        $lecturer = Lecturer::factory()->create(['name' => 'Budi Contoh', 'code' => 'D-03']);

        changeLecturer($lecturer, ['code' => ''])->assertSessionHasErrors('code');
        changeLecturer($lecturer, ['code' => 'd-03'])->assertSessionHasNoErrors();
    });
});

describe('deleting a lecturer', function () {
    it('also deletes the times, and writes down that someone is gone', function () {
        $lecturer = Lecturer::factory()->create(['name' => 'Ani Contoh']);
        $lecturer->times()->create(['term_id' => $this->term->id, 'day' => 1, 'from' => '08:00', 'until' => '10:00']);

        $this->delete("/lecturers/{$lecturer->id}")->assertRedirect('/lecturers')
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Dosen Ani Contoh dihapus']);

        expect(Lecturer::count())->toBe(0)->and(LecturerTime::count())->toBe(0)
            ->and(Activity::sole()->event)->toBe('deleted')
            ->and(Activity::sole()->toJson())->not->toContain('Ani');
    });

    it('has to wait for the classes', function () {
        $lecturer = Lecturer::factory()->create();
        $this->world->class([], [], [$lecturer]);

        $this->delete("/lecturers/{$lecturer->id}")->assertSessionHasErrors(['lecturer' => 'Masih dipakai 1 kelas di jadwal Contoh. Pindahkan kelasnya dulu.']);
        expect($lecturer->fresh())->not->toBeNull();
    });
});

it('goes to the list when someone else just deleted the lecturer', function (string $method, string $path) {
    $this->call($method, "/lecturers/999999{$path}")->assertRedirect('/lecturers')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Data ini sudah dihapus orang lain.']);
})->with([['GET', '/edit'], ['PUT', ''], ['DELETE', '']]);
