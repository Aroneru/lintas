<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Invented people for trying the app, all with the password "password".
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo accounts have a known password, so they are never created in production.');
        }

        $accounts = [
            ['admin@example.test', 'Admin Contoh', [Role::SuperAdmin, Role::Scheduler, Role::RoomManager]],
            ['superadmin@example.test', 'Super Admin Contoh', [Role::SuperAdmin]],
            ['penjadwal@example.test', 'Penjadwal Contoh', [Role::Scheduler]],
            ['ruang@example.test', 'Pengelola Ruang Contoh', [Role::RoomManager]],
            ['prodi@example.test', 'Admin Prodi Contoh', [Role::DepartmentAdmin]],
            ['dosen@example.test', 'Dosen Contoh', [Role::Lecturer]],
            ['mahasiswa@example.test', 'Mahasiswa Contoh', [Role::Student]],
        ];

        foreach ($accounts as [$email, $name, $roles]) {
            $user = User::firstOrNew(['email' => $email], ['name' => $name]);
            $user->forceFill(['password' => 'password', 'email_verified_at' => now()])->save();
            $user->syncRoles($roles);
        }
    }
}
