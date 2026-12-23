<?php

/*
 * Laravel Octane keeps the app in memory between requests, which makes it much
 * faster. It only runs in Docker, see docker/app/Dockerfile. These are only the
 * settings that differ from vendor/laravel/octane/config/octane.php.
 */
return [

    'server' => env('OCTANE_SERVER', 'frankenphp'),

    'caddy' => [
        'env' => [
            // Built files get another name when they change, so browsers may
            // keep them. Most are already compressed, see docker/app/compress.mjs.
            'CADDY_SERVER_EXTRA_DIRECTIVES' => <<<'CADDY'
                @built {
                    path /build/assets/*
                    file
                }
                handle @built {
                    header Cache-Control "public, max-age=31536000, immutable"
                    file_server {
                        precompressed br
                    }
                }
                CADDY,
        ],
    ],

];
