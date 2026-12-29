<?php

use App\Academic\Models\StudentGroup;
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
    $this->actingAs($this->scheduler = User::factory()->withRole(Role::Scheduler)->create());
});

/** @param  array<string, mixed>  $values  What is different from a class of the third semester */
function addGroup(array $values = []): TestResponse
{
    return test()->from('/groups/create')->post('/groups', [
        'term_id' => (string) test()->term->id, 'name' => 'TPL A', 'semester' => '3', 'parent' => 'auto', ...$values,
    ]);
}

/** @return array<string, mixed> What the form shows, with the names under which it sends it */
function groupInForm(StudentGroup $group): array
{
    return test()->get("/groups/{$group->id}/edit")->assertOk()->inertiaProps('group');
}

/** @param  array<string, mixed>  $values  What someone changes in the form */
function changeGroup(StudentGroup $group, array $values = []): TestResponse
{
    return test()->from("/groups/{$group->id}/edit")->put("/groups/{$group->id}", [...groupInForm($group), ...$values]);
}

/** @return array<string, string|null> The group that each one belongs to, by name */
function parentsOfGroups(): array
{
    return StudentGroup::with('parent')->orderBy('name')->get()->mapWithKeys(fn (StudentGroup $group): array => [$group->name => $group->parent?->name])->all();
}

it('is only for people who manage schedules', function (Role $role) {
    $group = $this->world->group();
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/groups')->assertForbidden();
    $this->get('/groups/create')->assertForbidden();
    $this->post('/groups')->assertForbidden();
    $this->get("/groups/{$group->id}/edit")->assertForbidden();
    $this->put("/groups/{$group->id}")->assertForbidden();
    $this->delete("/groups/{$group->id}")->assertForbidden();
    expect(StudentGroup::sole()->is($group))->toBeTrue();
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager, Role::SuperAdmin]);

describe('the list of groups', function () {
    it('has those of one semester, by year and name', function () {
        $class = $this->world->group('TPL A');
        $this->world->group('TPL A P1', $class);
        $this->world->group('MNJ B', semester: 5);
        $this->world->group('AGB C');
        $older = Term::factory()->create(['name' => 'Gasal 2025/2026', 'starts_on' => '2025-08-18']);
        StudentGroup::factory()->for($older)->create(['name' => 'Tahun lalu', 'semester' => 1]);

        $page = $this->get('/groups')->assertOk();

        expect($page->inertiaProps('groups.data'))->toHaveCount(4)
            ->and(array_column($page->inertiaProps('groups.data'), 'name'))->toBe(['AGB C', 'TPL A', 'TPL A P1', 'MNJ B'])
            ->and($page->inertiaProps('groups.data.2'))->toMatchArray(['name' => 'TPL A P1', 'semester' => 3, 'parent' => 'TPL A'])
            ->and($page->inertiaProps('terms'))->toBe([['id' => $this->term->id, 'name' => 'Gasal 2026/2027'], ['id' => $older->id, 'name' => 'Gasal 2025/2026']])
            // The newest one, if nobody chose another.
            ->and($page->inertiaProps('filters'))->toBe(['search' => '', 'term' => $this->term->id])
            ->and(array_column($this->get("/groups?term={$older->id}")->inertiaProps('groups.data'), 'name'))->toBe(['Tahun lalu']);
    });

    it('finds groups by a part of their name', function () {
        $this->world->group('TPL A');
        $this->world->group('TPL_B');

        expect(array_column($this->get('/groups?search=tpl_')->inertiaProps('groups.data'), 'name'))->toBe(['TPL_B']);
    });

    it('is empty without a semester', function () {
        $this->world->schedule->delete();
        $this->term->delete();

        expect($this->get('/groups')->assertOk()->inertiaProps('groups.data'))->toBe([])
            ->and($this->get('/groups')->inertiaProps('terms'))->toBe([]);
        $this->get('/groups/create')->assertRedirect('/groups');
    });
});

describe('a new group', function () {
    it('belongs to the class that its name says, and gets the groups that belong to it', function () {
        $this->world->group('TPL A P1');
        $this->world->group('TPL');

        addGroup()->assertSessionHasNoErrors()->assertRedirect("/groups?term={$this->term->id}")
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kelompok TPL A, semester 3 ditambahkan']);

        expect(parentsOfGroups())->toBe(['TPL' => null, 'TPL A' => 'TPL', 'TPL A P1' => 'TPL A'])
            ->and(Activity::orderBy('id')->get()->map(fn (Activity $entry): string => "{$entry->event} {$entry->properties['name']}")->all())
            ->toBe(['updated TPL A P1', 'created TPL A'])
            ->and(Activity::firstWhere('event', 'created')->attribute_changes['attributes'])->toEqual(['name' => 'TPL A', 'semester' => 3, 'parent' => 'TPL']);
    });

    it('belongs to nothing, or to another group, if someone says so', function () {
        $this->world->group('TPL A');
        $other = $this->world->group('Gabungan');

        addGroup(['name' => 'TPL A P1', 'parent' => ''])->assertSessionHasNoErrors();
        addGroup(['name' => 'TPL A P2', 'parent' => (string) $other->id])->assertSessionHasNoErrors();

        expect(parentsOfGroups())->toBe(['Gabungan' => null, 'TPL A' => null, 'TPL A P1' => null, 'TPL A P2' => 'Gabungan']);
    });

    it('starts in the semester that people were looking at', function () {
        $older = Term::factory()->create(['starts_on' => '2025-08-18']);

        expect($this->get("/groups/create?term={$older->id}")->inertiaProps('term.id'))->toBe($older->id)
            ->and($this->get('/groups/create')->inertiaProps('term.id'))->toBe($this->term->id)
            ->and($this->get('/groups/create')->inertiaProps('group'))->toBeNull();
    });

    it('is refused if it cannot be right', function (array $values, string $field, ?string $message = null) {
        $this->world->group('TPL A');
        StudentGroup::factory()->create(['name' => 'Semester lain']);

        addGroup(array_map(value(...), $values))->assertRedirect('/groups/create')
            ->assertSessionHasErrors($message === null ? $field : [$field => $message]);

        expect(StudentGroup::count())->toBe(2)->and(Activity::count())->toBe(0);
    })->with([
        'without a name' => [['name' => ' '], 'name'],
        'that is there already' => [['name' => 'tpl  a'], 'name', 'Semester 3 sudah punya kelompok tpl a.'],
        'with a sign that stands between groups' => [['name' => 'TPL C, TPL D'], 'name', 'Nama kelompok tidak boleh berisi koma atau titik koma.'],
        'with a long name' => [['name' => str_repeat('a', 61)], 'name'],
        'without its year' => [['name' => 'TPL C', 'semester' => ''], 'semester'],
        'in a year that does not exist' => [['name' => 'TPL C', 'semester' => '15'], 'semester'],
        'in a semester that does not exist' => [['name' => 'TPL C', 'term_id' => '999999'], 'term_id'],
        'within something that does not exist' => [['name' => 'TPL C', 'parent' => 'apa'], 'parent'],
        'within a group of another semester' => [['name' => 'TPL C', 'parent' => fn () => (string) StudentGroup::firstWhere('name', 'Semester lain')->id], 'parent'],
    ]);
});

describe('changing a group', function () {
    it('shows what is there, and changes nothing when someone saves just that', function (?string $parent) {
        $this->world->group('TPL A');
        $other = $this->world->group('Gabungan');
        $group = $this->world->group('TPL A P1', match ($parent) {
            'auto' => StudentGroup::firstWhere('name', 'TPL A'),
            'other' => $other,
            null => null,
        });
        $before = parentsOfGroups();

        expect(groupInForm($group))->toMatchArray([
            'name' => 'TPL A P1', 'semester' => 3,
            'parent' => match ($parent) {
                'auto' => 'auto',
                'other' => $other->id,
                null => '',
            },
        ]);
        changeGroup($group)->assertSessionHasNoErrors()->assertRedirect("/groups?term={$this->term->id}");

        expect(parentsOfGroups())->toBe($before)->and(Activity::count())->toBe(0);
    })->with(['as its name says' => ['auto'], 'within another group' => ['other'], 'on its own' => [null]]);

    it('keeps the practical groups of a class with a new name', function () {
        $class = $this->world->group('TPL A');
        $practical = $this->world->group('TPL A P1', $class);
        $this->world->group('TPL C P1');

        changeGroup($class, ['name' => 'TPL C'])->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kelompok TPL C, semester 3 tersimpan']);
        expect(parentsOfGroups())->toBe(['TPL A P1' => 'TPL C', 'TPL C' => null, 'TPL C P1' => 'TPL C']);

        // Now this one can follow, and its name says the same as before.
        expect(groupInForm($practical)['parent'])->toBe($class->id);
        changeGroup($practical, ['name' => 'TPL C P2'])->assertSessionHasNoErrors();
        expect(groupInForm($practical)['parent'])->toBe('auto');
    });

    it('writes down what is different', function () {
        $group = $this->world->group('TPL A');

        changeGroup($group, ['semester' => '5'])->assertSessionHasNoErrors();

        expect(Activity::sole()->only(['event', 'subject_type', 'causer_id']))->toBe(['event' => 'updated', 'subject_type' => 'student_group', 'causer_id' => $this->scheduler->id])
            ->and(Activity::sole()->attribute_changes->all())->toBe(['old' => ['semester' => 3], 'attributes' => ['semester' => 5]]);
    });

    it('never puts a group inside itself', function () {
        $class = $this->world->group('TPL A');
        $practical = $this->world->group('TPL A P1', $class);
        $half = $this->world->group('Setengah', $practical);
        $other = $this->world->group('MNJ B');

        expect(array_column($this->get("/groups/{$class->id}/edit")->inertiaProps('parents'), 'id'))->toBe([$other->id]);
        foreach ([$class, $practical, $half] as $inside) {
            changeGroup($class, ['parent' => (string) $inside->id])->assertSessionHasErrors('parent');
        }
        expect(parentsOfGroups())->toBe(['MNJ B' => null, 'Setengah' => 'TPL A P1', 'TPL A' => null, 'TPL A P1' => 'TPL A']);
    });

    it('also never does that when the names say so', function () {
        // Someone put the class inside its own practical group.
        $practical = $this->world->group('TPL A P1');
        $this->world->group('TPL A', $practical);

        changeGroup($practical, ['parent' => 'auto'])->assertSessionHasNoErrors();
        expect(parentsOfGroups())->toBe(['TPL A' => 'TPL A P1', 'TPL A P1' => null]);

        // And here, the name of a new group closes the circle.
        $inner = $this->world->group('MNJ B P1');
        $this->world->group('MNJ', $inner);
        addGroup(['name' => 'MNJ B'])->assertSessionHasNoErrors();
        expect(parentsOfGroups())->toMatchArray(['MNJ' => 'MNJ B P1', 'MNJ B' => 'MNJ', 'MNJ B P1' => null]);
    });

    it('never overwrites a change that this person has not seen', function () {
        $group = $this->world->group('TPL A');
        $seen = groupInForm($group);
        $this->travel(1)->minutes();
        changeGroup($group, ['name' => 'TPL B'])->assertSessionHasNoErrors();

        $this->put("/groups/{$group->id}", [...$seen, 'name' => 'TPL C'])->assertSessionHasErrors(['version' => __('common.changed_meanwhile')]);
        expect($group->refresh()->name)->toBe('TPL B');
    });

    it('stays in its semester', function () {
        $group = $this->world->group('TPL A');

        changeGroup($group, ['term_id' => (string) Term::factory()->create()->id])->assertSessionHasNoErrors();

        expect($group->refresh()->term_id)->toBe($this->term->id);
    });
});

describe('deleting a group', function () {
    it('writes that down, also for the groups that belonged to it', function () {
        $class = $this->world->group('TPL A');
        $this->world->group('TPL A P1', $class);

        $this->delete("/groups/{$class->id}")->assertRedirect("/groups?term={$this->term->id}")
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kelompok TPL A, semester 3 dihapus']);

        expect(parentsOfGroups())->toBe(['TPL A P1' => null])
            ->and(Activity::orderBy('id')->get()->map(fn (Activity $entry): string => "{$entry->event} {$entry->properties['name']}")->all())
            ->toBe(['deleted TPL A', 'updated TPL A P1']);
    });

    it('has to wait for its classes', function () {
        $group = $this->world->group('TPL A');
        $this->world->class([], [$group]);

        $this->delete("/groups/{$group->id}")->assertSessionHasErrors(['group' => 'Masih dipakai 1 kelas di jadwal Contoh. Pindahkan kelasnya dulu.']);
        expect($group->fresh())->not->toBeNull();
    });
});

it('goes to the list when someone else just deleted the group', function (string $method, string $path) {
    $this->call($method, "/groups/999999{$path}")->assertRedirect('/groups')
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Data ini sudah dihapus orang lain.']);
})->with([['GET', '/edit'], ['PUT', ''], ['DELETE', '']]);
