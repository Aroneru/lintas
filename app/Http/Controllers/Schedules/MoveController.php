<?php

namespace App\Http\Controllers\Schedules;

use App\Http\Controllers\Controller;
use App\Scheduling\AuditData;
use App\Scheduling\Models\Schedule;
use App\Scheduling\MoveData;
use App\Scheduling\ScheduleData;
use App\Support\Text;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where people can't get to their next class in time, on a map.
 */
class MoveController extends Controller
{
    public function __invoke(Request $request, Schedule $schedule, ScheduleData $schedules, AuditData $audits, MoveData $moves): Response|RedirectResponse
    {
        $result = $schedule->result;
        $line = Text::clean($request->query('between'));
        $problems = $result === null ? null : $moves->problems($result, $line);

        // A new check can find fewer problems than there were.
        if ($problems !== null && $problems->isEmpty()) {
            return redirect($problems->url($problems->lastPage()));
        }

        // Whoever chooses a line only asks for what changes with it.
        return Inertia::render('schedules/moves', [
            'schedule' => fn (): array => $schedules->about($schedule),
            'audit' => fn (): ?array => $audits->state($schedule->latestAudit),
            'result' => fn (): ?array => $audits->result($schedule),
            'moves' => fn (): array => $result === null ? [] : $moves->lines($result),
            'undrawn' => fn (): int => $result === null ? 0 : $moves->undrawn($result),
            'chosen' => $problems === null ? null : $line,
            'problems' => $problems,
            'tiles' => Inertia::once(fn (): array => config('lintas.map.tiles')),
        ]);
    }
}
