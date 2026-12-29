<?php

namespace App\Http\Controllers\Schedules;

use App\Http\Controllers\Controller;
use App\Scheduling\Actions\StartAudit;
use App\Scheduling\Models\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function store(Request $request, Schedule $schedule, StartAudit $startAudit): RedirectResponse
    {
        $startAudit->handle($schedule, $request->user());

        // With the same search as before.
        return back();
    }
}
