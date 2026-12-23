<?php

namespace App\Actions;

use App\Enums\Permission;
use App\Enums\Role;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Copies the roles and rights from the Role enum to the database. A migration
 * runs it, so changing rights means changing the enum and adding a migration.
 */
class SyncRoles
{
    public function __construct(private PermissionRegistrar $registrar) {}

    public function handle(): void
    {
        $this->registrar->forgetCachedPermissions();

        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value);
        }

        foreach (Role::cases() as $role) {
            RoleModel::findOrCreate($role->value)->syncPermissions($role->permissions());
        }

        $this->registrar->forgetCachedPermissions();
    }
}
