<?php

namespace App\Scheduling;

use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\AuditViolation;
use App\Validation\Level;
use App\Validation\Session;
use App\Validation\Validator;
use App\Validation\Violation;
use Illuminate\Support\Facades\DB;

/**
 * Checks a schedule and stores what is wrong with it.
 *
 * @phpstan-import-type Summary from Audit
 */
class RunAudit
{
    /**
     * How many problems of one kind are kept. More would help nobody: they
     * come from one mistake, such as a lecturer "to be decided" everywhere.
     */
    public const int MOST_OF_A_KIND = 1000;

    public function __construct(private LoadFacts $loadFacts) {}

    public function handle(Audit $audit): void
    {
        // Only one worker gets it, also if it is in the queue twice.
        $isMine = Audit::whereKey($audit->id)
            ->where('status', AuditStatus::Waiting)
            ->update(['status' => AuditStatus::Running, 'started_at' => now()]);

        if ($isMine === 0) {
            return;
        }

        $input = $this->loadFacts->handle($audit->refresh()->schedule);
        $audit->update(['facts_version' => $input->version(), 'rules' => $input->rules->values(), 'progress' => 20]);

        $violations = new Validator($input->facts)->violations($input->sessions);
        $audit->update(['progress' => 50]);

        $this->store($audit, $violations, new DescribeViolation($input));

        $audit->update([
            'status' => AuditStatus::Done,
            'progress' => 100,
            'summary' => $this->summary($input, $violations),
            'finished_at' => now(),
        ]);
        $this->forgetOlder($audit);
    }

    /**
     * @param  list<Violation>  $violations
     */
    private function store(Audit $audit, array $violations, DescribeViolation $describe): void
    {
        $counts = [];
        $kept = array_filter($violations, function (Violation $violation) use (&$counts): bool {
            $counts[$violation->rule->value] = ($counts[$violation->rule->value] ?? 0) + 1;

            return $counts[$violation->rule->value] <= self::MOST_OF_A_KIND;
        });

        $chunks = array_chunk($kept, 500);
        foreach ($chunks as $index => $chunk) {
            DB::table('audit_violations')->insert(array_map(function (Violation $violation) use ($audit, $describe): array {
                $row = $describe->row($violation);

                return ['audit_id' => $audit->id, ...$row, 'details' => json_encode($row['details'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)];
            }, $chunk));

            $audit->update(['progress' => 50 + intdiv(50 * ($index + 1), count($chunks) + 1)]);
        }
    }

    /**
     * @param  list<Violation>  $violations
     * @return Summary
     */
    private function summary(AuditInput $input, array $violations): array
    {
        $levels = array_count_values(array_map(fn (Violation $violation): string => $violation->level()->value, $violations));
        $missing = fn (callable $isMissing): int => count(array_filter($input->sessions, $isMissing));

        return [
            'classes' => count($input->sessions),
            'problems' => count($violations),
            'levels' => [
                'broken' => $levels[Level::Broken->value] ?? 0,
                'tight' => $levels[Level::Tight->value] ?? 0,
                'unknown' => $levels[Level::Unknown->value] ?? 0,
            ],
            'rules' => array_count_values(array_map(fn (Violation $violation): string => $violation->rule->value, $violations)),
            // Without these, a class can't have some of the problems. That
            // doesn't mean that everything is fine.
            'unchecked' => [
                'time' => $missing(fn (Session $class): bool => $class->day === null),
                'room' => $missing(fn (Session $class): bool => $class->room === null && $class->zone === null && ! $class->online),
                'size' => $missing(fn (Session $class): bool => $class->room !== null && $class->size === null),
                'groups' => $missing(fn (Session $class): bool => $class->groups === []),
                'lecturers' => $missing(fn (Session $class): bool => $class->lecturers === []),
            ],
        ];
    }

    /** Older audits only keep their numbers. */
    private function forgetOlder(Audit $audit): void
    {
        $audits = Audit::where('schedule_id', $audit->schedule_id);
        $latest = (clone $audits)->where('status', AuditStatus::Done)->max('id');

        AuditViolation::whereIn('audit_id', $audits->where('id', '<', $latest)->select('id'))->delete();
    }
}
