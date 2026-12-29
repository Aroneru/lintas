<?php

namespace App\Http\Controllers;

use App\Academic\Enums\StepFree;
use App\Academic\Models\Room;
use App\Enums\Permission;
use App\Gis\Enums\ShapeSource;
use App\Gis\MapData;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Scheduling\ScheduleData;
use App\Travel\TravelData;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, MapData $map, TravelData $travel, ScheduleData $schedules): Response
    {
        return Inertia::render('dashboard', [
            'campuses' => Inertia::once(fn (): array => $map->campuses()),
            'schedules' => $request->user()->can(Permission::ManageSchedules)
                ? $schedules->newest()->limit(3)->get()->map($schedules->row(...))
                : null,
            'counts' => $this->counts(),
            'gaps' => $request->user()->canAny([Permission::EditShapes, Permission::ManageRooms, Permission::ManageTravel])
                ? $this->gaps($request->user(), $travel)
                : null,
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function counts(): array
    {
        $rooms = Room::query()
            ->join('buildings', 'buildings.id', '=', 'rooms.building_id')
            ->groupBy('campus_id')
            ->selectRaw('campus_id, count(*) as total, count(*) filter (where synthetic) as synthetic')
            ->toBase()
            ->get()
            ->keyBy('campus_id');

        return Campus::query()
            ->withCount(['zones', 'buildings', 'buildings as named_buildings_count' => $this->named(...)])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (Campus $campus): array => [
                ...$campus->only(['code', 'name']),
                'zones' => $campus->zones_count,
                'buildings' => $campus->buildings_count,
                'named_buildings' => $campus->getAttribute('named_buildings_count'),
                'rooms' => $rooms[$campus->id]->total ?? 0,
                'synthetic_rooms' => $rooms[$campus->id]->synthetic ?? 0,
            ])
            ->all();
    }

    /**
     * Data that travel times and schedules need, and that someone with these
     * rights can complete.
     *
     * @return array<string, mixed>
     */
    private function gaps(Authorizable $user, TravelData $travel): array
    {
        return [
            'zones' => Zone::query()
                ->with('campus:id,code')
                ->where('shape_source', ShapeSource::Estimate)
                ->orderBy('code')
                ->get(['id', 'campus_id', 'code', 'name'])
                ->map(fn (Zone $zone): array => [
                    'id' => $zone->id,
                    'name' => $zone->recordedName(),
                    'campus' => $zone->campus->code,
                ]),
            'buildings' => Building::query()
                ->with(['campus:id,code', 'zone:id,code'])
                ->whereNull('zone_id')
                ->whereIn('id', Room::select('building_id'))
                ->orderBy('name')
                ->get(['id', 'campus_id', 'zone_id', 'name', 'code'])
                ->map(fn (Building $building): array => [
                    'id' => $building->id,
                    'name' => $building->label(),
                    'campus' => $building->campus->code,
                ]),
            'campuses' => Campus::query()
                ->whereDoesntHave('buildings', $this->named(...))
                ->orderBy('sort_order')
                ->get(['code', 'name'])
                ->map->only(['code', 'name']),
            'rooms' => $user->can(Permission::ManageRooms)
                ? Room::where('step_free', StepFree::Unknown)->count()
                : 0,
            'travel' => $user->can(Permission::ManageTravel)
                ? array_map(count(...), $travel->problems())
                : null,
        ];
    }

    /**
     * Rooms can only be in buildings that people can recognise, and nobody
     * recognises a building by an invented name.
     *
     * @param  Builder<Building>  $buildings
     */
    private function named(Builder $buildings): void
    {
        $buildings->where(fn (Builder $query) => $query
            ->where('code', '<>', '')
            ->orWhere(fn (Builder $query) => $query->where('name', '<>', '')->where('name_invented', false)));
    }
}
