<?php

namespace App\Http\Controllers\Travel;

use App\Enums\Permission;
use App\Gis\Models\Zone;
use App\Http\Controllers\Controller;
use App\Travel\Models\TravelPoint;
use App\Travel\Models\TravelSettings;
use App\Travel\TravelData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * How long it takes to get from one class to the next.
 */
class TravelController extends Controller
{
    public function index(Request $request, TravelData $travel): Response|RedirectResponse
    {
        $from = $request->integer('from');
        $to = $request->integer('to');

        if ($from > 0 && $to > 0) {
            return to_route('travel.show', [$from, $to]);
        }

        return Inertia::render('travel/index', [
            ...$this->shared($travel),
            'tables' => Inertia::once($travel->tables(...))->as("travel-tables:{$travel->version()}"),
            'peak' => $request->boolean('peak'),
            'problems' => $request->user()->can(Permission::ManageTravel) ? $travel->problems() : null,
        ]);
    }

    public function show(Request $request, TravelData $travel, Zone $from, Zone $to): Response
    {
        return Inertia::render('travel/show', [
            ...$this->shared($travel),
            'from' => $from->id,
            'to' => $to->id,
            'gap' => [
                'normal' => $travel->gap($from, $to, peak: false),
                'peak' => $travel->gap($from, $to, peak: true),
            ],
            'modes' => $travel->modes($from, $to),
            'routes' => $travel->routes($from, $to),
            'tiles' => Inertia::once(fn (): array => config('lintas.map.tiles')),
            'entered' => $request->user()->can(Permission::ManageTravel) ? $travel->entered($from, $to) : null,
        ]);
    }

    /**
     * Browsers keep what comes "once". The version in its name makes them ask
     * again after someone changed something.
     *
     * @return array<string, mixed>
     */
    private function shared(TravelData $travel): array
    {
        $routes = TravelPoint::query()->latest('calculated_at')->first(['calculated_at', 'map_date']);

        return [
            'campuses' => Inertia::once($travel->campuses(...))->as("travel-campuses:{$travel->version()}"),
            'peak_hours' => TravelSettings::current()->only(['peak_days', 'peak_periods']),
            // In words already: it takes a slow phone long to do this itself.
            'calculated' => $routes === null ? null : [
                'date' => $routes->calculated_at->translatedFormat('j F Y'),
                'map_date' => $routes->map_date?->translatedFormat('j F Y'),
            ],
        ];
    }
}
