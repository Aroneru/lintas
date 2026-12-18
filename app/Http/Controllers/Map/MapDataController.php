<?php

namespace App\Http\Controllers\Map;

use App\Gis\MapData;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

class MapDataController extends Controller
{
    public function __invoke(MapData $map): Response
    {
        return response($map->export(), headers: [
            'Content-Type' => 'application/geo+json',
            'Content-Disposition' => 'attachment; filename="lintas-osm.geojson"',
        ]);
    }
}
