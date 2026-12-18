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

];
