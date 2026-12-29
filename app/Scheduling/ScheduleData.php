<?php

namespace App\Scheduling;

use App\Scheduling\Models\Schedule;
use Illuminate\Database\Eloquent\Builder;

/**
 * What people see of schedules.
 */
class ScheduleData
{
    public function __construct(private readonly AuditData $audits) {}

    /**
     * The newest semester first, and in it the newest schedule, with all that
     * row() needs.
     *
     * @return Builder<Schedule>
     */
    public function newest(): Builder
    {
        return Schedule::query()
            ->join('terms', 'terms.id', '=', 'schedules.term_id')
            ->orderByDesc('terms.starts_on')
            ->orderByDesc('schedules.id')
            ->select('schedules.*')
            ->with(['term', 'creator:id,name', 'latestAudit', 'result'])
            ->withCount('classes');
    }

    /**
     * A schedule in a list, with what is wrong with it.
     *
     * @return array<string, mixed>
     */
    public function row(Schedule $schedule): array
    {
        return [
            ...$this->about($schedule),
            'audit' => $this->audits->state($schedule->latestAudit),
            'problems' => $schedule->result->summary['problems'] ?? null,
        ];
    }

    /**
     * What stands at the top of each page about one schedule.
     *
     * @return array<string, mixed>
     */
    public function about(Schedule $schedule): array
    {
        return [
            ...$schedule->only(['id', 'name', 'synthetic']),
            'term' => $schedule->term->name,
            'classes' => $schedule->hasAttribute('classes_count')
                ? $schedule->getAttribute('classes_count')
                : $schedule->classes()->count(),
            'added_at' => $schedule->created_at->toIso8601String(),
            'added_by' => $schedule->creator?->name,
        ];
    }
}
