<?php

namespace App\Http\Controllers\Travel;

use App\ChangeLog\ChangeLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Travel\TravelSettingsRequest;
use App\Support\Version;
use App\Travel\Models\TravelSettings;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How routes become minutes, for all pairs of zones together.
 */
class TravelSettingsController extends Controller
{
    public function edit(): Response
    {
        $settings = TravelSettings::current();

        return Inertia::render('travel/settings', [
            'settings' => [...$settings->values(), 'version' => $settings->updated_at->toJSON()],
        ]);
    }

    public function update(TravelSettingsRequest $request): RedirectResponse
    {
        $settings = TravelSettings::current();

        ChangeLog::record($settings, function () use ($settings, $request): void {
            Version::check($settings, $request->date('version'));
            $settings->update($request->settings());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('travel.settings_saved')]);

        return to_route('travel.index');
    }
}
