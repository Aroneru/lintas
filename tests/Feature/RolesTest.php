<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

it('gives each role exactly its rights', function (Role $role, array $rights) {
    $user = User::factory()->withRole($role)->create();

    $actual = array_filter(Permission::cases(), fn (Permission $permission) => $user->can($permission));

    expect(array_values(array_column($actual, 'name')))->toBe($rights);
})->with([
    'student' => [Role::Student, []],
    'lecturer' => [Role::Lecturer, []],
    'department admin' => [Role::DepartmentAdmin, []],
    'scheduler' => [Role::Scheduler, ['EditShapes', 'ManageRules', 'ManageSchedules', 'ManageTravel']],
    'room manager' => [Role::RoomManager, ['EditShapes', 'ManageRooms']],
    'super admin' => [Role::SuperAdmin, ['EditShapes', 'ManageRules', 'ManageTravel', 'ManageUsers', 'ViewChangeLog']],
]);

it('tells the pages what the user may do, and only the account details they need', function () {
    $this->actingAs(User::factory()->withRole(Role::Scheduler)->create(['name' => 'Penjadwal Uji']))
        ->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('auth.user.name', 'Penjadwal Uji')
            ->where('auth.can', [
                'editShapes' => true,
                'manageRooms' => false,
                'manageRules' => true,
                'manageSchedules' => true,
                'manageTravel' => true,
                'manageUsers' => false,
                'viewChangeLog' => false,
            ])
            ->missing('auth.user.password')
            ->missing('auth.user.roles')
            ->missing('auth.user.created_at'));
});

it('gives a name to every role in both languages', function (string $locale) {
    app()->setLocale($locale);

    foreach (Role::cases() as $role) {
        expect($role->label())->not->toStartWith('roles.');
    }
})->with(['id', 'en']);
