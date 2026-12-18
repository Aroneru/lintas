<?php

namespace App\Http\Controllers\Map;

use App\Gis\Actions\ChangePlace;
use App\Gis\Models\Campus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Map\CampusShapeRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class CampusShapeController extends Controller
{
    public function update(CampusShapeRequest $request, Campus $campus, ChangePlace $changePlace): RedirectResponse
    {
        $changePlace->saveCampus($campus, $request->shape(), $request->date('version'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('campuses.updated')]);

        return to_route('map', $campus);
    }
}
