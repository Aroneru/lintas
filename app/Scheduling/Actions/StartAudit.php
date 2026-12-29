<?php

namespace App\Scheduling\Actions;

use App\Models\User;
use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Jobs\AuditSchedule;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\Schedule;
use Illuminate\Support\Facades\DB;

/**
 * Asks the queue to check a schedule. Call this after a change is saved, and
 * not in the same transaction: an audit that is waiting could start before.
 */
class StartAudit
{
    /** After this many minutes, the queue has probably lost an audit. */
    private const int PATIENCE = 5;

    /**
     * @param  User|null  $by  Null for commands
     */
    public function handle(Schedule $schedule, ?User $by = null): Audit
    {
        return DB::transaction(function () use ($schedule, $by): Audit {
            Schedule::whereKey($schedule->id)->lockForUpdate()->value('id');

            // One that hasn't started yet will see the latest classes anyway.
            $waiting = $schedule->audits()->where('status', AuditStatus::Waiting)->latest('id')->first();
            if ($waiting?->created_at->isAfter(now()->subMinutes(self::PATIENCE))) {
                return $waiting;
            }
            $waiting?->delete();

            $audit = $schedule->audits()->create(['started_by' => $by?->id]);
            AuditSchedule::dispatch($audit)->afterCommit();

            return $audit;
        });
    }
}
