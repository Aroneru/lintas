<?php

namespace App\Http\Controllers\Travel;

use App\ChangeLog\ChangeLog;
use App\Gis\Models\Zone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Travel\TravelOverrideRequest;
use App\Support\Version;
use App\Travel\Enums\Mode;
use App\Travel\Models\TravelOverride;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Times that people set by hand. There is one per pair of zones and mode.
 */
class TravelOverrideController extends Controller
{
    public function update(TravelOverrideRequest $request, Zone $from, Zone $to, Mode $mode): RedirectResponse
    {
        $override = TravelOverride::firstOrNew(['from_zone_id' => $from->id, 'to_zone_id' => $to->id, 'mode' => $mode]);

        try {
            ChangeLog::record($override, function () use ($override, $request): void {
                Version::check($override, $request->date('version'));
                $override->fill($request->safe()->except('version'));

                // Whoever saves it without a change didn't decide about it.
                if ($override->isDirty()) {
                    $override->fill(['user_id' => $request->user()->id])->save();
                }
            }, ['mode' => $mode->value]);
        } catch (UniqueConstraintViolationException) {
            // Someone else set the first one at the same moment.
            throw ValidationException::withMessages(['version' => __('common.changed_meanwhile')]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('travel.override_saved')]);

        return back();
    }

    public function destroy(TravelOverride $override): RedirectResponse
    {
        ChangeLog::record($override, fn () => $override->delete(), ['mode' => $override->mode->value]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('travel.override_removed')]);

        return back();
    }
}
