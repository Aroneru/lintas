<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            Artisan::call('lintas:seed', ['--no-invented' => true], $this->command->getOutput());

            return;
        }

        $this->call(DemoUserSeeder::class);
        Artisan::call('lintas:seed', [], $this->command->getOutput());
    }
}
