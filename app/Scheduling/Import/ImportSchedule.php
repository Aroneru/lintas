<?php

namespace App\Scheduling\Import;

use App\Academic\Models\Term;
use App\Academic\NameLock;
use App\ChangeLog\ChangeLog;
use App\Models\User;
use App\Scheduling\Actions\SaveClasses;
use App\Scheduling\ClassData;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Support\Table\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves all classes of a file as a new schedule, or none of them.
 */
final class ImportSchedule
{
    public function __construct(
        private ScheduleFileCheck $check,
        private SaveClasses $saveClasses,
    ) {}

    /**
     * @param  string  $seen  The fingerprint of the report that the person agreed to
     *
     * @throws ValidationException When saving would do something else by now
     */
    public function handle(Table $file, Term $term, string $name, string $seen, ?User $by = null): Schedule
    {
        return DB::transaction(function () use ($file, $term, $name, $seen, $by): Schedule {
            NameLock::take();
            $report = $this->check->handle($file, $term);

            if ($report->refused() !== [] || $report->fingerprint() !== $seen) {
                throw ValidationException::withMessages(['fingerprint' => __('import.changed')]);
            }

            $schedule = new Schedule(['term_id' => $term->id, 'name' => $name, 'created_by' => $by?->id]);

            ChangeLog::record($schedule, function () use ($schedule, $report, $by): void {
                $schedule->save();
                $this->saveClasses->handle(
                    $schedule,
                    array_map(fn (ClassData $class): array => [$class, new ClassSession], $report->classes()),
                    $by,
                );
            }, ['source' => 'import']);

            return $schedule;
        });
    }
}
