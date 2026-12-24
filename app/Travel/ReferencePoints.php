<?php

namespace App\Travel;

use App\Travel\Models\TravelPoint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Chooses for each zone the building where all ways start and end: the one
 * with the shortest average distance to all others in the zone, where large
 * buildings count more. So a zone starts where most of its rooms probably are,
 * and not in the middle of a lawn.
 */
class ReferencePoints
{
    /** A point may move this far before the routes count as out of date. */
    private const int TOLERANCE_IN_METRES = 25;

    /**
     * Shops, hotels and roofs over parking lots stand on a campus, but nobody
     * has classes there. The same list as in data/tools/build_roads.py. A shed
     * is only chosen when the zone has nothing larger.
     */
    private const string POINTS = <<<'SQL'
        with parts as (
            select zone_id, id, ST_Transform(ST_PointOnSurface(shape), 32748) as spot, ST_Area(shape::geography) as area
            from buildings
            where zone_id is not null and coalesce(kind, '') not in ('commercial', 'retail', 'hotel', 'roof')
        ), candidates as (
            select a.zone_id, a.id, a.spot, a.area < 200 as is_shed, sum(ST_Distance(a.spot, b.spot) * b.area) / sum(b.area) as distance
            from parts a join parts b on b.zone_id = a.zone_id
            group by a.zone_id, a.id, a.spot, a.area
        ), chosen as (
            select distinct on (zone_id) zone_id, id, spot
            from candidates
            order by zone_id, is_shed, distance, id
        )
        select zones.id as zone_id, chosen.id as building_id,
            coalesce(ST_Transform(chosen.spot, 4326), ST_PointOnSurface(zones.shape)) as location
        from zones
            join campuses on campuses.id = zones.campus_id
            left join chosen on chosen.zone_id = zones.id
        order by campuses.sort_order, zones.id
        SQL;

    /**
     * As the map is now. These aren't saved yet.
     *
     * @return Collection<int, TravelPoint> By zone
     */
    public function current(): Collection
    {
        return TravelPoint::fromQuery(self::POINTS)
            ->each(function (TravelPoint $point): void {
                $point->exists = false;
            })
            ->load('zone.campus')
            ->toBase()
            ->keyBy('zone_id');
    }

    /**
     * Zones that are new, or whose point moved since the routes were calculated.
     *
     * @return list<int>
     */
    public function outdated(): array
    {
        return array_column(DB::select(sprintf(<<<'SQL'
            select points.zone_id
            from (%s) as points
                left join travel_points on travel_points.zone_id = points.zone_id
            where travel_points.id is null
                or ST_Distance(travel_points.location::geography, points.location::geography) > ?
            order by points.zone_id
            SQL, self::POINTS), [self::TOLERANCE_IN_METRES]), 'zone_id');
    }
}
