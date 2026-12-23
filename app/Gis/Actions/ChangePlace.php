<?php

namespace App\Gis\Actions;

use App\ChangeLog\ChangeLog;
use App\ChangeLog\Recorded;
use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Support\Version;
use Carbon\CarbonInterface;
use Clickbar\Magellan\Data\Geometries\MultiPolygon;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Everything people change on the map goes through here. It writes the change
 * log and brings the zones of the campus in line with the new shapes.
 */
class ChangePlace
{
    public function __construct(private AssignZones $assignZones) {}

    public function saveCampus(Campus $campus, MultiPolygon $shape, CarbonInterface $version): void
    {
        $this->change($campus, $campus, function () use ($campus, $shape, $version): void {
            Version::check($campus, $version);
            $campus->update(['shape' => $shape, 'shape_source' => ShapeSource::Manual]);
        });
    }

    /**
     * @param  array<string, mixed>  $details  Such as the name and the code
     * @param  MultiPolygon|null  $shape  Null if the outline stays as it is
     * @param  CarbonInterface|null  $version  The "updated_at" that the person saw, or null for a new place
     */
    public function save(Zone|Building $place, array $details, ?MultiPolygon $shape, ?CarbonInterface $version = null): void
    {
        $this->change($place->campus, $place, function () use ($place, $details, $shape, $version): void {
            if ($version !== null) {
                Version::check($place, $version);
            }

            $place->fill($details);

            // From now on, newer data from OpenStreetMap leaves these alone.
            if ($place->isDirty(array_keys($details))) {
                $place->details_edited = true;
            }

            // Whoever types a name knows the building by it.
            if ($place instanceof Building && $place->isDirty('name')) {
                $place->name_invented = false;
            }

            if ($shape !== null) {
                $place->fill(['shape' => $shape, 'shape_source' => ShapeSource::Manual]);
            }

            $place->save();
        });
    }

    public function delete(Zone|Building $place): void
    {
        $this->change($place->campus, $place, function () use ($place): void {
            $place->delete();

            // Otherwise the next load from OpenStreetMap would bring it back.
            if ($place->osm_id !== null) {
                DB::table('removed_places')->insertOrIgnore(['osm_id' => $place->osm_id, 'removed_at' => now()]);
            }
        });
    }

    private function change(Campus $campus, Model&Recorded $place, Closure $change): void
    {
        ChangeLog::record($place, function () use ($campus, $change): void {
            // One change per campus at a time. Otherwise two people who move
            // zones at the same moment could leave buildings in the old zone.
            Campus::whereKey($campus->id)->lockForUpdate()->value('id');

            $change();
            $this->assignZones->handle($campus);
        });
    }
}
