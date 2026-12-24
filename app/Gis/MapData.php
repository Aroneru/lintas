<?php

namespace App\Gis;

use App\Gis\Models\Campus;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Shapes for the map. PostGIS writes the GeoJSON itself, with six decimals
 * (11 cm), so hundreds of buildings don't have to become models first.
 *
 * Shapes are never arrays. Inertia looks inside every array for values that
 * load later, and with tens of thousands of coordinates that made the page
 * wait for seconds. The shapes of places even go out as text: the browser
 * copies every page into its history, and one piece of text is copied much
 * faster than thousands of numbers.
 */
class MapData
{
    /**
     * Every campus from west to east, with the straight distance to the next one.
     *
     * @return list<object{code: string, name: string, city: string, next_km: float|null}&stdClass>
     */
    public function campuses(): array
    {
        return $this->json(<<<'SQL'
            select coalesce(json_agg(json_build_object('code', code, 'name', name, 'city', city, 'next_km', next_km) order by sort_order), '[]')
            from (
                select *, round((ST_Distance(centre, lead(centre) over (order by sort_order)) / 1000)::numeric, 1) as next_km
                from (select *, ST_Centroid(shape)::geography as centre from campuses) as campuses
            ) as campuses
            SQL);
    }

    /**
     * @return object{shape: stdClass, area_m2: int}&stdClass
     */
    public function outline(Campus $campus): stdClass
    {
        return $this->json(<<<'SQL'
            select json_build_object(
                'shape', ST_AsGeoJSON(shape, 6)::json,
                'area_m2', round(ST_Area(ST_Transform(shape, 32748)))
            )
            from campuses
            where id = ?
            SQL, $campus->id);
    }

    /**
     * Empty values are left out, because most buildings have neither a name
     * nor a code. Each shape is GeoJSON text.
     *
     * @return object{zones: list<stdClass>, buildings: list<stdClass>, gates: list<stdClass>}&stdClass
     */
    public function places(Campus $campus): stdClass
    {
        return (object) [
            'zones' => $this->json(<<<'SQL'
                select coalesce(json_agg(json_build_object(
                    'id', id,
                    'code', code,
                    'name', name,
                    'area_m2', round(ST_Area(ST_Transform(shape, 32748))),
                    'shape_source', shape_source,
                    'updated_at', updated_at::text,
                    'shape', ST_AsGeoJSON(shape, 6)
                ) order by code), '[]')
                from zones
                where campus_id = ?
                SQL, $campus->id),
            'buildings' => $this->json(<<<'SQL'
                select coalesce(json_agg(json_strip_nulls(json_build_object(
                    'id', id,
                    'zone_id', zone_id,
                    'name', name,
                    'code', code,
                    'other_names', other_names,
                    'levels', levels,
                    'area_m2', round(ST_Area(ST_Transform(shape, 32748))),
                    'shape_source', shape_source,
                    'updated_at', updated_at::text,
                    'shape', ST_AsGeoJSON(shape, 6)
                )) order by name, code, id), '[]')
                from buildings
                where campus_id = ?
                SQL, $campus->id),
            'gates' => $this->json(<<<'SQL'
                select coalesce(json_agg(json_strip_nulls(json_build_object(
                    'id', id,
                    'name', name,
                    'kind', kind,
                    'position', position,
                    'location', ST_AsGeoJSON(location, 6)::json->'coordinates'
                )) order by name, id), '[]')
                from gates
                where campus_id = ?
                SQL, $campus->id),
        ];
    }

    /**
     * The outlines of all campuses as one GeoJSON file.
     */
    public function outlines(): string
    {
        return DB::scalar(<<<'SQL'
            select json_build_object('type', 'FeatureCollection', 'features', coalesce(json_agg(json_build_object(
                'type', 'Feature',
                'properties', json_build_object('campus', code),
                'geometry', ST_AsGeoJSON(shape, 7)::json
            ) order by sort_order), '[]'))::text
            from campuses
            SQL);
    }

    /**
     * Everything that came from OpenStreetMap, including corrections made here,
     * as one GeoJSON file. Its license (ODbL) asks us to share it alike.
     * Invented names stay out: they are neither from there nor true.
     */
    public function export(): string
    {
        return DB::scalar(<<<'SQL'
            select json_build_object(
                'type', 'FeatureCollection',
                'license', 'Open Database License (ODbL) 1.0, https://opendatacommons.org/licenses/odbl/1-0/',
                'attribution', '© OpenStreetMap contributors, https://www.openstreetmap.org/copyright',
                'features', json_agg(json_build_object(
                    'type', 'Feature',
                    'geometry', geometry,
                    'properties', json_strip_nulls(properties)
                ) order by campus_order, kind_order, id)
            )::text
            from (
                select sort_order as campus_order, 1 as kind_order, id, ST_AsGeoJSON(shape, 7)::json as geometry,
                    json_build_object('kind', 'campus', 'campus', code, 'name', name, 'shape_source', shape_source) as properties
                from campuses
                union all
                select campuses.sort_order, 2, zones.id, ST_AsGeoJSON(zones.shape, 7)::json,
                    json_build_object('kind', 'zone', 'campus', campuses.code, 'code', zones.code, 'name', zones.name,
                        'osm_id', zones.osm_id, 'shape_source', zones.shape_source)
                from zones join campuses on campuses.id = zones.campus_id
                union all
                select campuses.sort_order, 3, buildings.id, ST_AsGeoJSON(buildings.shape, 7)::json,
                    json_build_object('kind', 'building', 'campus', campuses.code, 'zone', zones.code,
                        'name', case when not buildings.name_invented then buildings.name end,
                        'code', buildings.code, 'other_names', buildings.other_names, 'levels', buildings.levels,
                        'osm_id', buildings.osm_id, 'shape_source', buildings.shape_source)
                from buildings join campuses on campuses.id = buildings.campus_id left join zones on zones.id = buildings.zone_id
                union all
                select campuses.sort_order, 4, gates.id, ST_AsGeoJSON(gates.location, 7)::json,
                    json_build_object('kind', 'gate', 'campus', campuses.code, 'name', gates.name, 'gate', gates.kind,
                        'position', gates.position, 'osm_id', gates.osm_id)
                from gates join campuses on campuses.id = gates.campus_id
            ) as places
            SQL);
    }

    /**
     * The one JSON value that a query returns.
     */
    private function json(string $query, int ...$bindings): mixed
    {
        return json_decode(DB::scalar($query, $bindings), flags: JSON_THROW_ON_ERROR);
    }
}
