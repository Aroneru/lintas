<?php

namespace App\Http\Controllers\Map;

use App\Academic\Models\Room;
use App\Gis\MapData;
use App\Gis\Models\Campus;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MapController extends Controller
{
    public function __invoke(MapData $map, ?Campus $campus = null): Response|RedirectResponse
    {
        if ($campus === null) {
            return to_route('map', Campus::orderBy('sort_order')->firstOrFail());
        }

        $locale = app()->getLocale();

        return Inertia::render('map/index', [
            'campuses' => Inertia::once(fn (): array => $map->campuses()),
            'tiles' => Inertia::once(fn (): array => config('lintas.map.tiles')),
            'campus' => [
                ...$campus->only(['code', 'name', 'city', 'address', 'official_area_ha', 'boundary_confidence', 'source_url', 'shape_source']),
                'main_units' => $campus->main_units[$locale],
                'current_use' => $campus->current_use[$locale],
                'updated_at' => $campus->updated_at->toDateTimeString(),
                ...$map->outline($campus),
            ],
            'places' => Inertia::defer(fn (): array => [
                ...$map->places($campus),
                'rooms' => $this->roomsPerBuilding($campus),
            ]),
        ]);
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
