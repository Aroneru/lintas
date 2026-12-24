<?php

return [

    /*
    | The background of the map. OpenStreetMap's own tiles are fine for light
    | use: https://operations.osmfoundation.org/policies/tiles/. The shapes of
    | campuses and buildings always come from our own database.
    */
    'map' => [
        'tiles' => [
            'url' => env('MAP_TILE_URL', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png'),
            'attribution' => env('MAP_TILE_ATTRIBUTION', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'),
            'max_zoom' => (int) env('MAP_TILE_MAX_ZOOM', 19),
        ],
    ],

    /*
    | OSRM calculates routes in Docker, see compose.yaml. It only runs during
    | "php artisan lintas:travel-times", pages never ask it anything.
    */
    'osrm' => [
        'ports' => [
            'walk' => (int) env('OSRM_WALK_PORT', 5441),
            'ride' => (int) env('OSRM_RIDE_PORT', 5442),
        ],
    ],

    /*
    | Vite's dev server writes this file while "composer dev" runs, and pages
    | then take their scripts and their first view from that server. The
    | browser tests point it somewhere else, so they always use the built
    | files, even while "composer dev" runs or after it left the file behind.
    | The path is relative to the project folder.
    */
    'hot_file' => base_path((string) env('HOT_FILE', 'public/hot')),

];
