<?php

namespace App\Scheduling\Jobs;

use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Models\Audit;
use App\Scheduling\RunAudit;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Checks a schedule in the background, see StartAudit.
 */
class AuditSchedule implements ShouldQueue
{
    use Queueable;

    /** The same schedule would fail again. */
    public int $tries = 1;

    /** Less than "retry_after" in config/queue.php, or a second worker would take it. */
    public int $timeout = 60;

    /** The schedule was deleted while this was waiting. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public Audit $audit) {}

    public function handle(RunAudit $runAudit): void
    {
        $runAudit->handle($this->audit);
    }

    public function failed(?Throwable $exception): void
    {
        $this->audit->violations()->delete();
        $this->audit->update(['status' => AuditStatus::Failed, 'finished_at' => now()]);
    }
}
