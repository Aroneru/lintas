<?php

namespace App\Http\Controllers\Map;

use App\Academic\Models\Room;
use App\Gis\MapData;
use App\Gis\MapPreview;
use App\Gis\Models\Campus;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class MapController extends Controller
{
    public function __invoke(MapData $map, MapPreview $preview, ?Campus $campus = null): Response|RedirectResponse
    {
        if ($campus === null) {
            return to_route('map', Campus::orderBy('sort_order')->firstOrFail());
        }

        $locale = app()->getLocale();
        $outline = $map->outline($campus);
        // Shown until the map is ready, see MapPreview.
        $drawing = route('map.preview', ['campus' => $campus, 'v' => $preview->version($campus)], absolute: false);

        return Inertia::render('map/index', [
            'campuses' => Inertia::once(fn (): array => $map->campuses()),
            'tiles' => Inertia::once(fn (): array => config('lintas.map.tiles')),
            'campus' => [
                ...$campus->only(['code', 'name', 'city', 'address', 'official_area_ha', 'boundary_confidence', 'source_url', 'shape_source']),
                'main_units' => $campus->main_units[$locale],
                'current_use' => $campus->current_use[$locale],
                'updated_at' => $campus->updated_at->toDateTimeString(),
                'shape' => $outline->shape,
                'area_m2' => $outline->area_m2,
            ],
            'preview' => $drawing,
            'places' => Inertia::defer(function () use ($map, $campus): stdClass {
                $places = $map->places($campus);
                $places->rooms = (object) $this->roomsPerBuilding($campus);

                return $places;
            }),
        ])->withViewData([
            'tileServer' => $this->tileServer(),
            'preloadImage' => $drawing,
            'extraScripts' => ['resources/js/map/campus-map.ts'],
        ]);
    }

    /**
     * Where the background of the map comes from. Null for our own server.
     */
    private function tileServer(): ?string
    {
        $address = str_replace('{s}', 'a', config('lintas.map.tiles.url'));

        return preg_match('~^https?://[^/]+~', $address, $server) === 1 ? $server[0] : null;
    }

    /**
     * Only the buildings that have rooms.
     *
     * @return array<int, int> Building => number of rooms
     */
    private function roomsPerBuilding(Campus $campus): array
    {
        return Room::query()
            ->whereRelation('building', 'campus_id', $campus->id)
            ->groupBy('building_id')
            ->selectRaw('building_id, count(*) as total')
            ->toBase()
            ->pluck('total', 'building_id')
            ->all();
    }
}
