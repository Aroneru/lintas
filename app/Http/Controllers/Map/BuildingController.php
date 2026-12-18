<?php

namespace App\Http\Controllers\Map;

use App\Academic\Models\Room;
use App\Gis\Actions\ChangePlace;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Map\BuildingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class BuildingController extends Controller
{
    public function __construct(private ChangePlace $changePlace) {}

    public function store(BuildingRequest $request, Campus $campus): RedirectResponse
    {
        $building = new Building;
        $building->campus()->associate($campus);
        $this->changePlace->save($building, $request->details(), $request->shape());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('buildings.created', ['name' => $building->name])]);

        return to_route('map', [$campus, 'building' => $building->id]);
    }

    public function update(BuildingRequest $request, Building $building): RedirectResponse
    {
        $this->changePlace->save($building, $request->details(), $request->shape(), $request->date('version'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('buildings.updated')]);

        return to_route('map', [$building->campus, 'building' => $building->id]);
    }

    public function destroy(Building $building): RedirectResponse
    {
        $rooms = Room::where('building_id', $building->id)->count();

        if ($rooms > 0) {
            throw ValidationException::withMessages(['building' => trans_choice('buildings.has_rooms', $rooms)]);
        }

        $this->changePlace->delete($building);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('buildings.deleted')]);

        return to_route('map', $building->campus);
    }
}
