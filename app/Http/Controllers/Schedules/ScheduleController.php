<?php

namespace App\Http\Controllers\Schedules;

use App\ChangeLog\ChangeLog;
use App\Http\Controllers\Controller;
use App\Scheduling\AuditData;
use App\Scheduling\ClassList;
use App\Scheduling\Models\Schedule;
use App\Scheduling\ScheduleData;
use App\Support\Text;
use App\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * All schedules, and what is wrong with each of them.
 */
class ScheduleController extends Controller
{
    public function index(ScheduleData $schedules): Response
    {
        return Inertia::render('schedules/index', [
            'schedules' => $schedules->newest()->paginate(50)->through($schedules->row(...)),
        ]);
    }

    public function show(Request $request, Schedule $schedule, ScheduleData $schedules, AuditData $audits, ClassList $classes): Response|RedirectResponse
    {
        $search = Text::clean($request->query('search'));
        $kind = Rule::tryFrom(Text::clean($request->query('kind')));
        $class = $request->filled('class') ? $classes->one($schedule, $request->integer('class')) : null;
        $problems = $schedule->result === null ? null : $audits->problems($schedule->result, $kind, $search, $class['id'] ?? null);

        // A new check can find fewer problems than there were.
        if ($problems !== null && $problems->isEmpty() && $problems->currentPage() > 1) {
            return redirect($problems->url($problems->lastPage()));
        }

        return Inertia::render('schedules/show', [
            'schedule' => $schedules->about($schedule),
            'audit' => $audits->state($schedule->latestAudit),
            'result' => $audits->result($schedule),
            // Whose problems these are, or null for all of them.
            'class' => $class,
            'kinds' => $audits->kinds($schedule->result, $kind, $search, $class['id'] ?? null),
            'problems' => $problems,
            'filters' => ['search' => $search, 'kind' => $kind->value ?? ''],
        ]);
    }

    public function destroy(Schedule $schedule): RedirectResponse
    {
        ChangeLog::record($schedule, fn () => $schedule->delete());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('schedules.deleted', ['name' => $schedule->name])]);

        return to_route('schedules.index');
    }
}
