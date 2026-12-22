<?php

use Illuminate\Foundation\DevCommands;

test('"composer dev" starts the normal web server, because Octane only runs in Docker', function () {
    $server = collect(DevCommands::commands())->firstWhere('name', 'server');

    expect($server['command'] ?? null)->toBe('php artisan serve');
});
