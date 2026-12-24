<?php

namespace App\Travel;

use App\Gis\Enums\Region;
use App\Travel\Models\TravelSettings;
use Illuminate\Support\Facades\DB;

/**
 * Reads everything that decides about travel times at once.
 */
class LoadTravelMatrix
{
    public function handle(): TravelMatrix
    {
        return new TravelMatrix($this->zones(), $this->routes(), [], TravelSettings::current());
    }

    /**
     * @return array<int, array{campus: int, region: Region}>
     */
    private function zones(): array
    {
        return DB::table('zones')
            ->join('campuses', 'campuses.id', '=', 'zones.campus_id')
            ->orderBy('campuses.sort_order')
            ->orderBy('zones.code')
            ->get(['zones.id', 'zones.campus_id', 'campuses.region'])
            ->mapWithKeys(fn (object $zone): array => [$zone->id => ['campus' => $zone->campus_id, 'region' => Region::from($zone->region)]])
            ->all();
    }

    /**
     * Without the lines for the map, which are large.
     *
     * @return array<int, array<int, array<string, list<array{by: 'walk'|'ride', to: string|null, metres: int, seconds: int|null}>>>>
     */
    private function routes(): array
    {
        $routes = [];
        foreach (DB::table('travel_routes')->get(['from_zone_id', 'to_zone_id', 'network', 'steps']) as $route) {
            $routes[$route->from_zone_id][$route->to_zone_id][$route->network] = json_decode($route->steps, true, flags: JSON_THROW_ON_ERROR);
        }

        return $routes;
    }
}
