<?php

namespace App\Http\Controllers\Rooms;

use App\Academic\Actions\SaveRoom;
use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Academic\Models\RoomBlock;
use App\Academic\RoomCodes;
use App\ChangeLog\ChangeLog;
use App\Enums\Permission;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\RoomRequest;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\UsedByClasses;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    private const BUILDING = ['building:id,campus_id,zone_id,name,code', 'building.campus:id,code,name', 'building.zone:id,code'];

    public function index(Request $request): Response|RedirectResponse
    {
        $search = Text::clean($request->query('search'));
        $campuses = Campus::orderBy('sort_order')->get(['id', 'code', 'name']);
        $campus = $campuses->firstWhere('code', $request->query('campus'));
        $building = Building::with('zone:id,code')->find($request->integer('building'), ['id', 'zone_id', 'name', 'code']);
        $type = RoomType::tryFrom(Text::clean($request->query('type')));
        $stepFree = StepFree::tryFrom(Text::clean($request->query('step_free')));
        $status = RoomStatus::tryFrom(Text::clean($request->query('status')));
        $capacity = max(0, $request->integer('capacity'));

        $rooms = Room::query()
            ->join('buildings', 'buildings.id', '=', 'rooms.building_id')
            ->join('campuses', 'campuses.id', '=', 'buildings.campus_id')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereAny(['rooms.code', 'buildings.name', 'buildings.code', 'buildings.other_names'], 'ilike', Text::containing($search))
                ->orWhereHas('aliases', fn (Builder $query) => $query->where('code', 'ilike', Text::containing($search)))))
            ->when($campus, fn (Builder $query, Campus $campus) => $query->where('buildings.campus_id', $campus->id))
            ->when($building, fn (Builder $query, Building $building) => $query->where('building_id', $building->id))
            ->when($type, fn (Builder $query, RoomType $type) => $query->where('type', $type))
            ->when($stepFree, fn (Builder $query, StepFree $stepFree) => $query->where('step_free', $stepFree))
            ->when($status, fn (Builder $query, RoomStatus $status) => $query->where('status', $status))
            ->where('capacity', '>=', $capacity)
            ->orderBy('campuses.sort_order')
            ->orderBy('rooms.code')
            ->select('rooms.*')
            ->with(self::BUILDING)
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Room $room): array => [
                ...$room->only(['id', 'code', 'floor', 'capacity', 'type', 'step_free', 'status', 'synthetic']),
                'building' => $room->building->label(),
                'campus' => $room->building->campus->name,
            ]);

        // The last room of the last page was just deleted.
        if ($rooms->isEmpty() && $rooms->currentPage() > 1) {
            return redirect($rooms->url($rooms->lastPage()));
        }

        return Inertia::render('rooms/index', [
            'rooms' => $rooms,
            'filters' => [
                'search' => $search,
                'campus' => $campus->code ?? '',
                'type' => $type->value ?? '',
                'capacity' => $capacity ?: '',
                'step_free' => $stepFree->value ?? '',
                'status' => $status->value ?? '',
            ],
            'building' => $building ? ['id' => $building->id, 'name' => $building->label()] : null,
            'campuses' => $campuses->map->only(['code', 'name']),
            'options' => $this->options(),
        ]);
    }

    public function show(Request $request, Room $room): Response
    {
        $room->load([...self::BUILDING, 'aliases', 'facilities']);

        return Inertia::render('rooms/show', [
            'room' => [
                ...$room->only(['id', 'code', 'floor', 'capacity', 'type', 'step_free', 'status', 'managed_by', 'synthetic']),
                'building' => [
                    'id' => $room->building->id,
                    'name' => $room->building->label(),
                    'campus' => $room->building->campus->only(['code', 'name']),
                ],
                'facilities' => $room->facilities->pluck('name'),
                'aliases' => $room->aliases->pluck('code'),
                'blocks' => $room->blocks()->where('ends_at', '>', now())->get()->map(fn (RoomBlock $block): array => [
                    'id' => $block->id,
                    'starts_at' => $block->starts_at->toIso8601String(),
                    'ends_at' => $block->ends_at->toIso8601String(),
                    'reason' => $block->reason,
                ]),
                ...($request->user()->can(Permission::ManageRooms) ? ['note' => $room->note] : []),
            ],
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function store(RoomRequest $request, SaveRoom $saveRoom): RedirectResponse
    {
        $room = $saveRoom->handle($request->room());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('rooms.created', ['code' => $room->code])]);

        return to_route('rooms.show', $room);
    }

    public function edit(Room $room): Response
    {
        return $this->form($room);
    }

    public function update(RoomRequest $request, Room $room, SaveRoom $saveRoom): RedirectResponse
    {
        $saveRoom->handle($request->room(), $room, $request->date('version'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('rooms.updated', ['code' => $room->code])]);

        return to_route('rooms.show', $room);
    }

    public function destroy(Room $room): RedirectResponse
    {
        UsedByClasses::check(fn () => ChangeLog::record($room, function () use ($room): void {
            RoomCodes::lock();
            $room->delete();
        }), ClassSession::where('room_id', $room->id), 'room');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('rooms.deleted', ['code' => $room->code])]);

        return to_route('rooms.index');
    }

    private function form(?Room $room = null): Response
    {
        return Inertia::render('rooms/form', [
            'room' => $room === null ? null : [
                ...$room->only(['id', 'code', 'building_id', 'floor', 'capacity', 'type', 'step_free', 'status', 'managed_by', 'note', 'synthetic']),
                'facilities' => $room->facilities()->pluck('name'),
                'aliases' => $room->aliases()->pluck('code'),
                'version' => $room->updated_at->toDateTimeString(),
            ],
            'buildings' => $this->buildings($room),
            'facilities' => Facility::orderBy('name')->pluck('name'),
            'options' => $this->options(),
        ]);
    }

    /**
     * Buildings that people can recognise, by campus. Most buildings from
     * OpenStreetMap have no name, so they need one on the map first.
     *
     * @return list<array{campus: string, buildings: list<array{id: int, name: string}>}>
     */
    private function buildings(?Room $room): array
    {
        return array_values(Building::query()
            ->with(['campus:id,name,sort_order', 'zone:id,code'])
            ->whereAny(['name', 'code'], '<>', '')
            ->orWhere('id', $room?->building_id)
            ->get(['id', 'campus_id', 'zone_id', 'name', 'code'])
            ->sortBy(fn (Building $building): string => $building->label(), SORT_NATURAL | SORT_FLAG_CASE)
            ->groupBy('campus_id')
            ->sortBy(fn (Collection $buildings): int => $buildings->firstOrFail()->campus->sort_order)
            ->map(fn (Collection $buildings): array => [
                'campus' => $buildings->firstOrFail()->campus->name,
                'buildings' => array_values($buildings
                    ->map(fn (Building $building): array => ['id' => $building->id, 'name' => $building->label()])
                    ->all()),
            ])
            ->all());
    }

    /**
     * @return array<string, list<string>>
     */
    private function options(): array
    {
        return [
            'types' => array_column(RoomType::cases(), 'value'),
            'step_free' => array_column(StepFree::cases(), 'value'),
            'statuses' => array_column(RoomStatus::cases(), 'value'),
        ];
    }
}
