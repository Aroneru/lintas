<?php

namespace App\Travel\Import;

use App\Gis\Models\Building;
use App\Gis\Models\Zone;
use App\Support\Csv;
use App\Travel\Actions\StoreRoutes;
use App\Travel\Models\TravelPoint;
use App\Travel\Models\TravelRoute;
use App\Travel\Routing\Network;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Support\Carbon;

/**
 * The calculated routes as files in data/seed, for everyone who doesn't want
 * to run OSRM first.
 */
class RouteFiles
{
    private const string POINTS = 'osm/travel_points.csv';

    private const string ROUTES = 'osm/travel_routes.csv';

    public function __construct(private StoreRoutes $storeRoutes) {}

    /**
     * Loads the routes, unless the database has the same or newer ones.
     *
     * @return bool Whether it loaded them
     */
    public function load(string $folder): bool
    {
        $rows = Csv::read("{$folder}/".self::POINTS);
        $stored = TravelPoint::query()->latest('calculated_at')->first();

        if ($stored?->calculated_at->gte($this->moment($rows[0]['calculated_at']))) {
            return false;
        }

        $zones = $this->zones($rows);
        $buildings = Building::whereIn('osm_id', array_column($rows, 'building_osm_id'))->pluck('id', 'osm_id');

        $points = [];
        foreach ($rows as $row) {
            if (isset($zones["{$row['campus']} {$row['zone']}"])) {
                $points[] = new TravelPoint([
                    'zone_id' => $zones["{$row['campus']} {$row['zone']}"],
                    'building_id' => $buildings[$row['building_osm_id']] ?? null,
                    'location' => Point::makeGeodetic((float) $row['lat'], (float) $row['lon']),
                    'map_date' => $this->moment($row['map_date']),
                    'calculated_at' => $this->moment($row['calculated_at']),
                ]);
            }
        }

        $this->storeRoutes->handle($points, $this->routes(Csv::read("{$folder}/".self::ROUTES), $zones));

        return true;
    }

    public function save(string $folder): void
    {
        $points = TravelPoint::with(['zone.campus', 'building'])->orderBy('id')->get();
        $zones = $points->pluck('zone', 'zone_id');

        Csv::write("{$folder}/".self::POINTS, $points->map(fn (TravelPoint $point): array => [
            'campus' => $point->zone->campus->code,
            'zone' => $point->zone->code,
            'zone_osm_id' => $point->zone->osm_id,
            'building_osm_id' => $point->building?->osm_id,
            'lat' => sprintf('%.6F', $point->location->getLatitude()),
            'lon' => sprintf('%.6F', $point->location->getLongitude()),
            'map_date' => $point->map_date?->toIso8601ZuluString(),
            'calculated_at' => $point->calculated_at->toIso8601ZuluString(),
        ]));

        $steps = [];
        foreach (TravelRoute::query()->orderBy('id')->get() as $route) {
            foreach ($route->steps as $index => $step) {
                $steps[] = [
                    'from_campus' => $zones[$route->from_zone_id]->campus->code,
                    'from_zone' => $zones[$route->from_zone_id]->code,
                    'to_campus' => $zones[$route->to_zone_id]->campus->code,
                    'to_zone' => $zones[$route->to_zone_id]->code,
                    'network' => $route->network->value,
                    'step' => $index + 1,
                    ...$step,
                    'line' => $route->lines[$index],
                ];
            }
        }

        Csv::write("{$folder}/".self::ROUTES, $steps);
    }

    /**
     * Finds the zones of a file in the database. Someone may have given a zone
     * another code, or deleted it.
     *
     * @param  list<array<string, string>>  $rows
     * @return array<string, int> Campus and code in the file => id
     */
    private function zones(array $rows): array
    {
        $all = Zone::with('campus')->get();
        $byOsmId = $all->whereNotNull('osm_id')->pluck('id', 'osm_id');
        $byCode = $all->whereNull('osm_id')->mapWithKeys(fn (Zone $zone): array => ["{$zone->campus->code} {$zone->code}" => $zone->id]);

        $zones = [];
        foreach ($rows as $row) {
            $key = "{$row['campus']} {$row['zone']}";
            $zones[$key] = $byOsmId[$row['zone_osm_id']] ?? $byCode[$key] ?? null;
        }

        return array_filter($zones);
    }

    /**
     * @param  list<array<string, string>>  $rows  One per step
     * @param  array<string, int>  $zones
     * @return list<TravelRoute>
     */
    private function routes(array $rows, array $zones): array
    {
        $routes = [];
        foreach ($rows as $row) {
            $from = $zones["{$row['from_campus']} {$row['from_zone']}"] ?? null;
            $to = $zones["{$row['to_campus']} {$row['to_zone']}"] ?? null;

            if ($from !== null && $to !== null) {
                $route = $routes["{$from} {$to} {$row['network']}"]
                    ??= new TravelRoute(['from_zone_id' => $from, 'to_zone_id' => $to, 'network' => $row['network'], 'steps' => [], 'lines' => []]);

                $route->steps = [...$route->steps, [
                    'by' => Network::from($row['by'])->value,
                    'to' => $row['to'] ?: null,
                    'metres' => (int) $row['metres'],
                    'seconds' => $row['seconds'] === '' ? null : (int) $row['seconds'],
                ]];
                $route->lines = [...$route->lines, $row['line']];
            }
        }

        return array_values($routes);
    }

    /**
     * Files have UTC, and the database has the time of the app.
     */
    private function moment(string $text): ?Carbon
    {
        return $text === '' ? null : Carbon::parse($text)->timezone(config('app.timezone'));
    }
}
