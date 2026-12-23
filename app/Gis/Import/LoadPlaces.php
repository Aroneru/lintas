<?php

namespace App\Gis\Import;

use App\Gis\Actions\AssignZones;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Support\Csv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Loads campuses, zones, buildings and gates from data/seed. Running it again
 * brings in newer files. Whatever people changed in Lintas stays as it is, and
 * what they deleted stays away.
 */
class LoadPlaces
{
    public function __construct(private AssignZones $assignZones) {}

    /**
     * @param  bool  $resetShapes  Back to OpenStreetMap: also replace the shapes that people
     *                             corrected, and bring back the places that they deleted
     */
    public function handle(string $folder, bool $resetShapes = false): LoadReport
    {
        return DB::transaction(function () use ($folder, $resetShapes): LoadReport {
            if ($resetShapes) {
                DB::table('removed_places')->delete();
            }

            $tables = [
                'campuses' => $this->campuses($folder, $resetShapes),
                'zones' => $this->zones($folder, $resetShapes),
                'buildings' => $this->buildings($folder, $resetShapes),
                'gates' => $this->gates($folder),
            ];

            $tables['zones']['created'] += $this->zonesForWholeCampuses($resetShapes);

            foreach (Campus::all() as $campus) {
                $this->assignZones->handle($campus);
            }

            return new LoadReport($tables);
        });
    }

    /**
     * @return array{created: int, updated: int, unchanged: int}
     */
    private function campuses(string $folder, bool $resetShapes): array
    {
        $shapes = [];
        foreach ($this->features("{$folder}/osm/campuses.geojson") as $feature) {
            $shapes[$feature['properties']['campus']] = $feature['geometry'];
        }

        $rows = [];
        foreach (Csv::read("{$folder}/campuses.csv") as $index => $row) {
            $rows[] = [
                ...$row,
                'sort_order' => $index + 1,
                'shape' => $shapes[$row['campus']] ?? throw new RuntimeException("campuses.geojson has no outline for {$row['campus']}."),
            ];
        }

        return $this->upsert('campuses', ['code'], $rows, [
            'code' => "item->>'campus'",
            'sort_order' => "(item->>'sort_order')::int",
            'name' => "item->>'name'",
            'region' => "item->>'region'",
            'city' => "item->>'city'",
            'address' => "item->>'address'",
            'postal_code' => "nullif(item->>'postal_code', '')",
            'official_area_ha' => "nullif(item->>'official_area_ha', '')::numeric",
            'main_units' => "jsonb_build_object('id', item->>'main_units_id', 'en', item->>'main_units_en')",
            'current_use' => "jsonb_build_object('id', item->>'current_use_id', 'en', item->>'current_use_en')",
            'boundary_confidence' => "item->>'confidence_boundary'",
            'source_url' => "item->>'source_url'",
            'sourced_on' => "(item->>'access_date')::date",
            'shape' => "ST_Multi(ST_GeomFromGeoJSON(item->'shape'))",
            'shape_source' => "'osm'",
        ], $this->protected($resetShapes));
    }

    /**
     * @return array{created: int, updated: int, unchanged: int}
     */
    private function zones(string $folder, bool $resetShapes): array
    {
        return $this->upsert('zones', ['osm_id'], $this->notRemoved($this->features("{$folder}/osm/zones.geojson")), [
            'campus_id' => "(select id from campuses where code = item->'properties'->>'campus')",
            'osm_id' => "item->'properties'->>'osm_id'",
            'code' => "item->'properties'->>'zone'",
            'name' => "item->'properties'->>'name'",
            'shape' => "ST_Multi(ST_GeomFromGeoJSON(item->'geometry'))",
            'shape_source' => "case when item->'properties'->>'shape' like 'placeholder%' then 'estimate' else 'osm' end",
        ], $this->protected($resetShapes, ['code', 'name']));
    }

    /**
     * @return array{created: int, updated: int, unchanged: int}
     */
    private function buildings(string $folder, bool $resetShapes): array
    {
        $buildings = $this->named(
            $this->notRemoved($this->features("{$folder}/osm/buildings.geojson")),
            "{$folder}/building_names.csv",
        );

        return $this->upsert('buildings', ['osm_id'], $buildings, [
            'campus_id' => "(select id from campuses where code = item->'properties'->>'campus')",
            'osm_id' => "item->'properties'->>'osm_id'",
            'name' => "item->'properties'->>'name'",
            'name_invented' => "coalesce((item->'properties'->>'name_invented')::boolean, false)",
            'code' => "item->'properties'->>'short_name'",
            'other_names' => "item->'properties'->>'alt_name'",
            'kind' => "item->'properties'->>'building'",
            'levels' => "case when item->'properties'->>'levels' ~ '^[0-9]{1,2}$' then (item->'properties'->>'levels')::int end",
            'shape' => "ST_Multi(ST_GeomFromGeoJSON(item->'geometry'))",
            'shape_source' => "'osm'",
        ], $this->protected($resetShapes, ['name', 'name_invented', 'code', 'other_names', 'levels']));
    }

    /**
     * @return array{created: int, updated: int, unchanged: int}
     */
    private function gates(string $folder): array
    {
        return $this->upsert('gates', ['campus_id', 'osm_id'], $this->features("{$folder}/osm/gates.geojson"), [
            'campus_id' => "(select id from campuses where code = item->'properties'->>'campus')",
            'osm_id' => "item->'properties'->>'osm_id'",
            'name' => "item->'properties'->>'name'",
            'kind' => "item->'properties'->>'kind'",
            'position' => "item->'properties'->>'position'",
            'location' => "ST_SetSRID(ST_GeomFromGeoJSON(item->'geometry'), 4326)",
        ]);
    }

    /**
     * Travel times go from zone to zone, so a campus that isn't divided gets
     * one zone for everything.
     *
     * @return int How many zones were added
     */
    private function zonesForWholeCampuses(bool $resetShapes): int
    {
        if ($resetShapes) {
            DB::update("update zones set shape_source = 'campus' where osm_id is null and code = ?", [Zone::WHOLE_CAMPUS]);
        }

        return DB::affectingStatement(<<<'SQL'
            insert into zones (campus_id, code, name, shape, shape_source, created_at, updated_at)
            select id, ?, name, shape, 'campus', now(), now()
            from campuses
            where not exists (select from zones where zones.campus_id = campuses.id)
            SQL, [Zone::WHOLE_CAMPUS]);
    }

    /**
     * Which columns stay as they are, and when.
     *
     * @param  list<string>  $details
     * @return array<string, string> Column => condition on the existing row
     */
    private function protected(bool $resetShapes, array $details = []): array
    {
        return [
            ...array_fill_keys($details, 'details_edited'),
            ...($resetShapes ? [] : array_fill_keys(['shape', 'shape_source'], "shape_source = 'manual'")),
        ];
    }

    /**
     * Adds new rows and updates the rows that are different, in one query.
     *
     * @param  list<string>  $key  The columns that identify a row
     * @param  list<array<string, mixed>>  $items
     * @param  array<string, string>  $columns  Column => SQL that reads it from "item"
     * @param  array<string, string>  $protected  Column => condition on the existing row
     * @return array{created: int, updated: int, unchanged: int}
     */
    private function upsert(string $table, array $key, array $items, array $columns, array $protected = []): array
    {
        $new = [];
        foreach (array_diff(array_keys($columns), $key) as $column) {
            $new["{$table}.{$column}"] = isset($protected[$column])
                ? "case when {$table}.{$protected[$column]} then {$table}.{$column} else excluded.{$column} end"
                : "excluded.{$column}";
        }

        $assignments = [];
        foreach ($new as $column => $value) {
            $assignments[] = str_replace("{$table}.", '', $column)." = {$value}";
        }

        $rows = DB::select(sprintf(
            <<<'SQL'
                insert into %1$s (%2$s, created_at, updated_at)
                select %3$s, now(), now()
                from jsonb_array_elements(?::jsonb) as item
                on conflict (%4$s) do update
                set %5$s, updated_at = now()
                where (%6$s) is distinct from (%7$s)
                returning old.id is null as created
                SQL,
            $table,
            implode(', ', array_keys($columns)),
            implode(', ', $columns),
            implode(', ', $key),
            implode(', ', $assignments),
            implode(', ', array_keys($new)),
            implode(', ', $new),
        ), [json_encode($items, JSON_THROW_ON_ERROR)]);

        $created = count(array_filter(array_column($rows, 'created')));

        return [
            'created' => $created,
            'updated' => count($rows) - $created,
            'unchanged' => count($items) - count($rows),
        ];
    }

    /**
     * @return list<array{properties: array<string, mixed>, geometry: array<string, mixed>}>
     */
    private function features(string $path): array
    {
        return File::json($path, JSON_THROW_ON_ERROR)['features'];
    }

    /**
     * Gives a building that has no name in OpenStreetMap the one from the
     * file. Most of these are invented, until someone who knows the campus
     * changes them in Lintas.
     *
     * @param  list<array{properties: array<string, mixed>, geometry: array<string, mixed>}>  $features
     * @return list<array{properties: array<string, mixed>, geometry: array<string, mixed>}>
     */
    private function named(array $features, string $path): array
    {
        $names = array_column(Csv::read($path), null, 'osm_id');

        return array_map(function (array $feature) use ($names): array {
            $row = $names[$feature['properties']['osm_id']] ?? null;

            if ($row !== null && ! isset($feature['properties']['name'])) {
                $feature['properties']['name'] = $row['name'];
                $feature['properties']['name_invented'] = $row['source'] === 'invented';
            }

            return $feature;
        }, $features);
    }

    /**
     * @param  list<array{properties: array<string, mixed>, geometry: array<string, mixed>}>  $features
     * @return list<array{properties: array<string, mixed>, geometry: array<string, mixed>}>
     */
    private function notRemoved(array $features): array
    {
        $removed = DB::table('removed_places')->pluck('osm_id')->flip();

        return array_values(array_filter(
            $features,
            fn (array $feature): bool => ! $removed->has($feature['properties']['osm_id']),
        ));
    }
}
