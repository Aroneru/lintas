<?php

use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\Storage;

test('"composer dev" starts the normal web server, because Octane only runs in Docker', function () {
    $server = collect(DevCommands::commands())->firstWhere('name', 'server');

    expect($server['command'] ?? null)->toBe('php artisan serve');
});

test('pages look for the dev server of Vite where the settings say', function (array $settings, string $file) {
    $_SERVER = [...$_SERVER, ...$settings];

    try {
        $this->refreshApplication();
    } finally {
        unset($_SERVER['HOT_FILE']);
    }

    expect(app(Vite::class)->hotFile())->toBe(base_path($file));
})->with([
    'where Vite writes it, for "composer dev"' => [[], 'public/hot'],
    'somewhere else, for the browser tests' => [['HOT_FILE' => 'storage/framework/testing/hot'], 'storage/framework/testing/hot'],
]);

test('uploaded files are kept where the settings say', function (array $settings, string $folder) {
    $_SERVER = [...$_SERVER, ...$settings];

    try {
        $this->refreshApplication();
    } finally {
        unset($_SERVER['PRIVATE_FILES']);
    }

    expect(str_replace('\\', '/', Storage::disk('local')->path('room-files')))
        ->toBe(str_replace('\\', '/', base_path("{$folder}/room-files")));
})->with([
    'in the usual place' => [[], 'storage/app/private'],
    'somewhere else, for the browser tests' => [['PRIVATE_FILES' => 'storage/framework/testing/files'], 'storage/framework/testing/files'],
]);
