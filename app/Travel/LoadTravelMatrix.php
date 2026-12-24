<?php

namespace App\Travel;

use App\Gis\Enums\Region;
use App\Travel\Enums\Mode;
use App\Travel\Enums\Origin;
use App\Travel\Models\TravelSettings;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Reads everything that decides about travel times at once.
 */
class LoadTravelMatrix
{
    public function handle(): TravelMatrix
    {
        $settings = TravelSettings::current();

        return new TravelMatrix($this->zones(), $this->routes(), $this->entered($settings->peakHours()), $settings);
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

    /**
     * What people entered: the time that someone set by hand first, and then
     * what the measurements say together.
     *
     * @return array<int, array<int, array<string, list<EnteredTime>>>>
     */
    private function entered(PeakHours $peakHours): array
    {
        $entered = [];
        foreach (DB::table('travel_overrides')->get() as $override) {
            $entered[$override->from_zone_id][$override->to_zone_id][$override->mode][] =
                new EnteredTime(Origin::Manual, $override->minutes, $override->peak_minutes);
        }

        // Traffic doesn't make a walk longer, so those all count as normal.
        $inPeak = fn (stdClass $run): bool => $run->mode !== Mode::Walk->value
            && $peakHours->includesMoment(Date::parse($run->started_at));

        foreach (DB::table('travel_runs')->get()->groupBy(['from_zone_id', 'to_zone_id', 'mode'])->all() as $from => $byZone) {
            foreach ($byZone as $to => $byMode) {
                foreach ($byMode as $mode => $runs) {
                    [$peak, $normal] = $runs->partition($inPeak);
                    $entered[$from][$to][$mode][] = EnteredTime::measured($normal->pluck('minutes')->all(), $peak->pluck('minutes')->all());
                }
            }
        }

        return $entered;
    }
}
