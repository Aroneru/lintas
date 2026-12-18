<?php

use App\Enums\Role;
use App\Models\User;
use App\Notifications\AccountCreated;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = User::factory()->withRole(Role::SuperAdmin)->create();
});

it('is only for super admins', function (Role $role) {
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get('/users')->assertForbidden();
    $this->post('/users', [])->assertForbidden();
    $this->patch("/users/{$this->admin->id}", [])->assertForbidden();
    $this->delete("/users/{$this->admin->id}")->assertForbidden();
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::Scheduler, Role::RoomManager]);

it('sends guests to the login page', function () {
    $this->get('/users')->assertRedirect('/login');
});

it('lists accounts and finds them by name or email', function () {
    User::factory()->withRole(Role::Lecturer)->create(['name' => 'Dosen Contoh', 'email' => 'dosen@example.test']);

    $this->actingAs($this->admin)->get('/users?search=CONTOH')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('users/index')
            ->has('users.data', 1)
            ->where('users.data.0.email', 'dosen@example.test')
            ->where('users.data.0.roles', ['lecturer']));
});

it('goes to the last page when a page no longer exists', function () {
    $this->actingAs($this->admin)->get('/users?search=a&page=9')->assertRedirect('/users?search=a&page=1');
});

it('creates an account and emails a link to set the password', function () {
    Notification::fake();

    $this->actingAs($this->admin)->post('/users', [
        'name' => 'Pengelola Baru',
        'email' => 'Pengelola@Example.test',
        'roles' => ['room_manager', 'scheduler'],
    ])->assertRedirect()->assertSessionHasNoErrors();

    $user = User::where('email', 'pengelola@example.test')->sole();
    expect($user->hasAllRoles([Role::RoomManager, Role::Scheduler]))->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeFalse();

    $token = null;
    Notification::assertSentTo($user, AccountCreated::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    $this->post('/logout');
    $this->post('/reset-password', [
        'token' => $token,
        'email' => $user->email,
        'password' => 'kata-sandi-panjang',
        'password_confirmation' => 'kata-sandi-panjang',
    ])->assertSessionHasNoErrors();

    // The link only reached this address, so the address is verified too.
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->post('/login', ['email' => 'PENGELOLA@example.test', 'password' => 'kata-sandi-panjang']);
    $this->assertAuthenticatedAs($user);
});

it('explains what is wrong with a new account', function () {
    $this->actingAs($this->admin)->post('/users', [
        'name' => '',
        'email' => strtoupper($this->admin->email),
        'roles' => ['rektor'],
    ])->assertSessionHasErrors(['name', 'email', 'roles.0']);

    $this->post('/users', ['name' => 'A', 'email' => 'a@example.test', 'roles' => []])
        ->assertSessionHasErrors('roles');
});

it('changes roles and records who did it, without personal data in the log', function () {
    $user = User::factory()->withRole(Role::Student)->create(['name' => 'Nama Rahasia', 'email' => 'rahasia@example.test']);

    $this->actingAs($this->admin)->patch("/users/{$user->id}", [
        'name' => 'Nama Rahasia',
        'email' => 'rahasia@example.test',
        'roles' => ['lecturer'],
    ])->assertSessionHasNoErrors();

    $entry = Activity::sole();
    expect($user->fresh()->hasExactRoles(Role::Lecturer))->toBeTrue()
        ->and($entry->causer_id)->toBe($this->admin->id)
        ->and($entry->subject_type)->toBe('user')
        ->and($entry->attribute_changes->toArray())->toBe(['old' => ['roles' => ['student']], 'attributes' => ['roles' => ['lecturer']]])
        ->and(json_encode($entry->toArray()))->not->toContain('Rahasia')->not->toContain('rahasia');
});

it('asks to verify the email again when an admin changes it', function () {
    $user = User::factory()->withRole(Role::Student)->create();

    $this->actingAs($this->admin)->patch("/users/{$user->id}", [
        'name' => $user->name, 'email' => 'lain@example.test', 'roles' => ['student'],
    ]);

    expect($user->fresh()->email)->toBe('lain@example.test')->and($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('always keeps one super admin', function () {
    $this->actingAs($this->admin)->patch("/users/{$this->admin->id}", [
        'name' => $this->admin->name, 'email' => $this->admin->email, 'roles' => ['scheduler'],
    ])->assertSessionHasErrors('roles');
    $this->delete("/users/{$this->admin->id}")->assertSessionHasErrors(['user' => __('users.delete_self')]);
    $this->delete('/settings/profile', ['password' => 'password'])->assertSessionHasErrors('password');

    expect($this->admin->fresh()->hasRole(Role::SuperAdmin))->toBeTrue();

    // With a second super admin, the first one may go.
    $second = User::factory()->withRole(Role::SuperAdmin)->create();
    $this->actingAs($second)->delete("/users/{$this->admin->id}")->assertSessionHasNoErrors();
    expect(User::whereKey($this->admin->id)->exists())->toBeFalse();
});

it('leads to the dashboard after giving up your own rights', function () {
    User::factory()->withRole(Role::SuperAdmin)->create();

    $this->actingAs($this->admin)->from('/users')->patch("/users/{$this->admin->id}", [
        'name' => $this->admin->name, 'email' => $this->admin->email, 'roles' => ['lecturer'],
    ])->assertRedirect('/dashboard');
});

it('removes the sessions of a deleted account', function () {
    $user = User::factory()->withRole(Role::Student)->create();
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $user->id, 'payload' => '', 'last_activity' => 0]);

    $this->actingAs($this->admin)->delete("/users/{$user->id}")->assertSessionHasNoErrors();

    expect(User::whereKey($user->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();
});

it('creates one demo account per role, but never in production', function () {
    $this->seed(DemoUserSeeder::class);
    expect(User::role(Role::RoomManager)->where('email', 'ruang@example.test')->exists())->toBeTrue()
        ->and(User::where('email', 'like', '%@example.test')->count())->toBeGreaterThanOrEqual(count(Role::cases()));

    app()->detectEnvironment(fn () => 'production');
    expect(fn () => (new DemoUserSeeder)->run())->toThrow(RuntimeException::class);
});
