<?php

namespace App\Travel\Actions;

use App\Gis\Models\Campus;
use App\Travel\Models\TravelPoint;
use App\Travel\Models\TravelRoute;
use App\Travel\PickupPoint;
use App\Travel\ReferencePoints;
use App\Travel\Routing\Network;
use App\Travel\Routing\Osrm;
use App\Travel\Routing\Ways;
use Clickbar\Magellan\Data\Geometries\Point;

/**
 * Finds the ways between all zones of a region with OSRM, and stores them.
 *
 * A leg says by what, from which place and to which place.
 *
 * @phpstan-type Leg array{Network, int, int}
 */
class CalculateRoutes
{
    /** Nobody walks further from one class to the next. */
    private const int LONGEST_WALK_IN_METRES = 5000;

    public function __construct(private ReferencePoints $referencePoints, private StoreRoutes $storeRoutes) {}

    /**
     * @param  list<PickupPoint>  $pickupPoints
     */
    public function handle(Osrm $osrm, array $pickupPoints): void
    {
        $points = $this->referencePoints->current()->values();

        // The places are numbered: first the zones, then the pick-up points.
        $ways = new Ways($osrm, [
            ...array_map(fn (TravelPoint $point): Point => $point->location, $points->all()),
            ...array_map(fn (PickupPoint $pickupPoint): Point => $pickupPoint->location, $pickupPoints),
        ]);
        $stops = $names = [];
        foreach ($pickupPoints as $index => $pickupPoint) {
            $stops[$pickupPoint->campus][] = count($points) + $index;
            $names[count($points) + $index] = $pickupPoint->name;
        }

        $routes = [];
        foreach ($points as $a => $from) {
            foreach ($points as $b => $to) {
                foreach ($this->legs($ways, $stops, $a, $from->zone->campus, $b, $to->zone->campus) as $network => $legs) {
                    $routes[] = new TravelRoute([
                        'from_zone_id' => $from->zone_id,
                        'to_zone_id' => $to->zone_id,
                        'network' => $network,
                        'steps' => array_map(fn (array $leg): array => $this->step($ways, $names, ...$leg), $legs),
                        'lines' => array_map(fn (array $leg): string => $ways->line(...$leg), $legs),
                    ]);
                }
            }
        }

        $points->each->fill(['map_date' => $ways->table(Network::Walk)->mapDate(), 'calculated_at' => now()]);
        $this->storeRoutes->handle($points, $routes);
    }

    /**
     * What the ways from one zone to another consist of.
     *
     * @param  array<string, list<int>>  $stops  The pick-up points of each campus
     * @return array<string, non-empty-list<Leg>> By network
     */
    private function legs(Ways $ways, array $stops, int $a, Campus $from, int $b, Campus $to): array
    {
        if ($a === $b || $from->region !== $to->region) {
            return [];
        }

        $walk = $ways->table(Network::Walk)->metres($a, $b);
        $ride = $from->is($to) ? null : $this->fastestRide($ways, $a, $stops[$from->code] ?? [], $stops[$to->code] ?? [], $b);

        return array_filter([
            'walk' => $walk !== null && $walk <= self::LONGEST_WALK_IN_METRES ? [[Network::Walk, $a, $b]] : null,
            'ride' => $ride,
        ]);
    }

    /**
     * Tries all pick-up points of both campuses. The nearest one is often not
     * the best, because of one-way streets.
     *
     * @param  list<int>  $stopsHere
     * @param  list<int>  $stopsThere
     * @return non-empty-list<Leg>|null
     */
    private function fastestRide(Ways $ways, int $from, array $stopsHere, array $stopsThere, int $to): ?array
    {
        $fastest = null;
        $shortest = INF;

        foreach ($stopsHere as $here) {
            foreach ($stopsThere as $there) {
                $legs = [[Network::Walk, $from, $here], [Network::Ride, $here, $there], [Network::Walk, $there, $to]];
                $seconds = array_map(fn (array $leg): float => $ways->table($leg[0])->seconds($leg[1], $leg[2]) ?? INF, $legs);

                if (array_sum($seconds) < $shortest) {
                    $shortest = array_sum($seconds);
                    $fastest = $legs;
                }
            }
        }

        return $fastest;
    }

    /**
     * Walks have no seconds, because their speed is a setting.
     *
     * @param  array<int, string>  $names  Of the pick-up points
     * @return array{by: string, to: string|null, metres: int, seconds: int|null}
     */
    private function step(Ways $ways, array $names, Network $by, int $from, int $to): array
    {
        $table = $ways->table($by);

        return [
            'by' => $by->value,
            'to' => $names[$to] ?? null,
            'metres' => (int) round((float) $table->metres($from, $to)),
            'seconds' => $by === Network::Ride ? (int) round((float) $table->seconds($from, $to)) : null,
        ];
    }
}
