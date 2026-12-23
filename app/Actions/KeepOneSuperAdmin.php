<?php

namespace App\Actions;

use App\Enums\Role;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class KeepOneSuperAdmin
{
    /**
     * Runs a change, and undoes it if nobody would be left who can manage
     * accounts. The lock covers two super admins removing each other at once.
     *
     * @param  string  $field  The form field that shows the message
     */
    public function handle(string $field, Closure $change): void
    {
        DB::transaction(function () use ($field, $change): void {
            DB::table('roles')->where('name', Role::SuperAdmin->value)->lockForUpdate()->first();
            $hadOne = User::role(Role::SuperAdmin)->exists();

            $change();

            if ($hadOne && User::role(Role::SuperAdmin)->doesntExist()) {
                throw ValidationException::withMessages([$field => __('users.last_super_admin')]);
            }
        });
    }
}
