<?php

namespace App\Http\Controllers\Schedules;

use App\ChangeLog\ChangeLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Schedules\RulesRequest;
use App\Scheduling\Models\ScheduleRules;
use App\Support\Version;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The hours, the breaks and the minutes for each SKS, for all schedules.
 */
class RulesController extends Controller
{
    public function edit(): Response
    {
        $rules = ScheduleRules::current();

        return Inertia::render('rules/edit', [
            'rules' => [...$rules->values(), 'version' => $rules->updated_at->toJSON()],
        ]);
    }

    public function update(RulesRequest $request): RedirectResponse
    {
        $rules = ScheduleRules::current();

        ChangeLog::record($rules, function () use ($rules, $request): void {
            Version::check($rules, $request->date('version'));
            // The database keeps lists in its own order, which would look like
            // a change.
            $rules->fill($request->values())->touch();
            $rules->refresh();
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('rules.saved')]);

        return to_route('rules.edit');
    }
}
