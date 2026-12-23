<?php

namespace App\Gis\Actions;

use App\Gis\Models\Campus;
use Illuminate\Support\Facades\DB;

/**
 * Brings the zones of a campus in line with the shapes on the map. Nobody
 * sets the zone of a building by hand, so map and data can't disagree.
 *
 * It leaves "updated_at" of the buildings alone, because someone who is
 * editing a building shouldn't be stopped by a change to a zone.
 */
class AssignZones
{
    /**
     * A building this close to a zone still belongs to it. Faculty areas in
     * OpenStreetMap often leave out an auditorium right next to them.
     */
    public const REACH_IN_METRES = 40;

    /**
     * @return int How many buildings got another zone
     */
    public function handle(Campus $campus): int
    {
        DB::update(<<<'SQL'
            update zones
            set shape = campuses.shape, updated_at = now()
            from campuses
            where zones.campus_id = campuses.id
                and campuses.id = ?
                and zones.shape_source = 'campus'
                and zones.shape is distinct from campuses.shape
            SQL, [$campus->id]);

        // The nearest zone. Inside a zone the distance is zero, and where
        // zones overlap the smallest one wins. Distances are in metres,
        // because 32748 (UTM zone 48S) is a flat map of this part of Java.
        return DB::update(<<<'SQL'
            with places as materialized (
                select id, ST_PointOnSurface(ST_Transform(shape, 32748)) as point
                from buildings
                where campus_id = :campus
            ), areas as materialized (
                select id, ST_Transform(shape, 32748) as shape
                from zones
                where campus_id = :campus
            )
            update buildings
            set zone_id = found.zone_id
            from (
                select places.id, (
                    select areas.id
                    from areas
                    where ST_DWithin(areas.shape, places.point, :reach)
                    order by ST_Distance(areas.shape, places.point), ST_Area(areas.shape), areas.id
                    limit 1
                ) as zone_id
                from places
            ) as found
            where buildings.id = found.id
                and buildings.zone_id is distinct from found.zone_id
            SQL, ['campus' => $campus->id, 'reach' => self::REACH_IN_METRES]);
    }
}
