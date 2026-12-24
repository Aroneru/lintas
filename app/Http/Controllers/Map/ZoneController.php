<?php

namespace App\Http\Controllers\Map;

use App\Gis\Actions\ChangePlace;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Map\ZoneRequest;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\UsedByClasses;
use App\Travel\Models\TravelOverride;
use App\Travel\Models\TravelRun;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ZoneController extends Controller
{
    public function __construct(private ChangePlace $changePlace) {}

    public function store(ZoneRequest $request, Campus $campus): RedirectResponse
    {
        $zone = new Zone;
        $zone->campus()->associate($campus);
        $this->changePlace->save($zone, $request->details(), $request->shape());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('zones.created', ['name' => $zone->code])]);

        return to_route('map', [$campus, 'zone' => $zone->id]);
    }

    public function update(ZoneRequest $request, Zone $zone): RedirectResponse
    {
        $this->changePlace->save($zone, $request->details(), $request->shape(), $request->date('version'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('zones.updated', ['name' => $zone->code])]);

        return to_route('map', [$zone->campus, 'zone' => $zone->id]);
    }

    public function destroy(Zone $zone): RedirectResponse
    {
        // Travel times go from zone to zone, so a campus can't do without.
        if (Zone::where('campus_id', $zone->campus_id)->count() === 1) {
            throw ValidationException::withMessages(['zone' => __('zones.last_one')]);
        }

        $times = TravelRun::touching($zone)->count() + TravelOverride::touching($zone)->count();

        if ($times > 0) {
            throw ValidationException::withMessages(['zone' => trans_choice('zones.has_times', $times)]);
        }

        UsedByClasses::check(fn () => $this->changePlace->delete($zone), ClassSession::where('zone_id', $zone->id), 'zone');

        Inertia::flash('toast', ['type' => 'success', 'message' => __('zones.deleted', ['name' => $zone->code])]);

        return to_route('map', $zone->campus);
    }
}
