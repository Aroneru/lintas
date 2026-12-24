<?php

namespace App\Http\Controllers\Travel;

use App\ChangeLog\ChangeLog;
use App\Gis\Models\Zone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Travel\TravelRunRequest;
use App\Travel\Models\TravelRun;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Trips that people timed.
 */
class TravelRunController extends Controller
{
    public function store(TravelRunRequest $request, Zone $from, Zone $to): RedirectResponse
    {
        $run = new TravelRun([
            ...$request->validated(),
            'from_zone_id' => $from->id,
            'to_zone_id' => $to->id,
            'user_id' => $request->user()->id,
        ]);
        ChangeLog::record($run, fn () => $run->save(), ['mode' => $run->mode->value]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('travel.run_added')]);

        return back();
    }

    public function destroy(TravelRun $run): RedirectResponse
    {
        ChangeLog::record($run, fn () => $run->delete(), ['mode' => $run->mode->value]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('travel.run_removed')]);

        return back();
    }
}
