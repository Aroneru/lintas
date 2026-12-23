<?php

use Illuminate\Foundation\DevCommands;
use Illuminate\Foundation\Vite;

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
