<?php

namespace App\Scheduling;

use App\Academic\Models\Lecturer;
use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\AuditViolation;
use App\Scheduling\Models\Schedule;
use App\Support\Text;
use App\Validation\Rule;
use App\Validation\Weeks;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * What people see of the checks of a schedule.
 */
class AuditData
{
    /** The kinds of problems as people see them. Travel comes first: other tools find the rest too. */
    public const array ORDER = [
        Rule::TravelTooShort, Rule::RegionSameDay, Rule::LongWalk, Rule::TravelUnknown,
        Rule::LecturerOverlap, Rule::GroupOverlap, Rule::RoomOverlap,
        Rule::LecturerUnavailable, Rule::RoomBlocked, Rule::OutsideHours, Rule::BreakTime,
        Rule::RoomTooSmall, Rule::RoomWrongType, Rule::RoomLacksFacility,
    ];

    /** A check takes a few seconds. After this many, nobody seems to work through the queue. */
    private const int PATIENCE = 30;

    /**
     * How far the latest check is.
     *
     * @return array{status: AuditStatus, progress: int, late: bool}|null
     */
    public function state(?Audit $audit): ?array
    {
        return $audit === null ? null : [
            'status' => $audit->status,
            'progress' => $audit->progress,
            'late' => $this->isBusy($audit) && ($audit->started_at ?? $audit->created_at)->isBefore(now()->subSeconds(self::PATIENCE)),
        ];
    }

    /**
     * The latest result, which can be older than the latest check.
     *
     * @return array<string, mixed>|null
     */
    public function result(Schedule $schedule): ?array
    {
        $result = $schedule->result;
        if ($result === null) {
            return null;
        }

        return [
            'at' => $result->finished_at?->toIso8601String(),
            'classes' => $result->summary['classes'] ?? 0,
            'problems' => $result->summary['problems'] ?? 0,
            'levels' => $result->summary['levels'] ?? [],
            'unchecked' => $result->summary['unchecked'] ?? [],
            'capped' => max([0, ...array_values($result->summary['rules'] ?? [])]) > RunAudit::MOST_OF_A_KIND,
            // A new result is on its way already.
            'outdated' => ! $this->isBusy($schedule->latestAudit) && $result->isOutdated(),
        ];
    }

    /**
     * How many problems of each kind there are, with the chosen kind also if
     * the search finds none of it.
     *
     * @param  int|null  $class  Only the problems of this class
     * @return list<array{rule: Rule, count: int}>
     */
    public function kinds(?Audit $result, ?Rule $chosen, string $search, ?int $class = null): array
    {
        $counts = $result === null ? [] : $this->found($result, $search, $class)->toBase()
            ->groupBy('rule')->selectRaw('rule, count(*) as count')->pluck('count', 'rule')->all();

        $kinds = array_map(fn (Rule $rule): array => ['rule' => $rule, 'count' => $counts[$rule->value] ?? 0], self::ORDER);

        return array_values(array_filter($kinds, fn (array $kind): bool => $kind['count'] > 0 || $kind['rule'] === $chosen));
    }

    /**
     * The problems themselves, of one kind or of all.
     *
     * @param  int|null  $class  Only the problems of this class
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function problems(Audit $result, ?Rule $kind, string $search, ?int $class = null): LengthAwarePaginator
    {
        return $this->page($this->found($result, $search, $class)
            ->when($kind, fn (Builder $query, Rule $kind) => $query->where('rule', $kind)));
    }

    /**
     * Problems by kind: the impossible ones first, then the ones that miss the
     * most minutes.
     *
     * @param  Builder<AuditViolation>  $problems
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(Builder $problems): LengthAwarePaginator
    {
        $page = $problems
            ->orderByRaw('array_position(?::text[], rule::text)', ['{'.implode(',', array_column(self::ORDER, 'value')).'}'])
            // Broken, tight, unknown: that is also their alphabetical order.
            ->orderBy('level')
            ->orderByRaw('shortfall desc nulls last')
            ->orderBy('id')
            ->paginate(50)
            ->withQueryString();

        $lecturers = Lecturer::findMany($page->getCollection()->pluck('details.lecturers')->flatten()->unique())->pluck('name', 'id')->all();

        return $page->through(fn (AuditViolation $violation): array => $this->problem($violation, $lecturers));
    }

    /**
     * @param  array<int, string>  $lecturers  Names by id
     * @return array<string, mixed>
     */
    private function problem(AuditViolation $violation, array $lecturers): array
    {
        return [
            ...$violation->only(['id', 'rule', 'level', 'gap', 'buffer', 'shortfall']),
            'weeks' => $violation->weeks === Weeks::ALL ? null : WeekText::write($violation->weeks),
            'way' => $violation->from_zone_id === null || $violation->to_zone_id === null
                ? null
                : [$violation->from_zone_id, $violation->to_zone_id],
            ...$violation->details,
            // What someone can change now, unless the class is gone.
            'first' => ['id' => $violation->first_class_id, ...$violation->details['first']],
            'second' => $violation->details['second'] === null ? null : ['id' => $violation->second_class_id, ...$violation->details['second']],
            // Only numbers are stored, so these are the names of today.
            'lecturers' => array_map(fn (int $id): ?string => $lecturers[$id] ?? null, $violation->details['lecturers']),
        ];
    }

    /**
     * The problems in which this text is, or which are about a class of a
     * lecturer with this name.
     *
     * @return Builder<AuditViolation>
     */
    private function found(Audit $result, string $search, ?int $class): Builder
    {
        $taught = DB::table('class_session_lecturer')
            ->join('lecturers', 'lecturers.id', '=', 'lecturer_id')
            ->whereAny(['lecturers.name', 'lecturers.code'], 'ilike', Text::containing($search))
            ->select('class_session_id');

        return AuditViolation::where('audit_id', $result->id)
            ->when($class, fn (Builder $query, int $class) => $query->whereAny(['first_class_id', 'second_class_id'], $class))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('search', 'ilike', Text::containing($search))
                ->orWhereIn('first_class_id', $taught)
                ->orWhereIn('second_class_id', $taught)));
    }

    private function isBusy(?Audit $audit): bool
    {
        return in_array($audit?->status, [AuditStatus::Waiting, AuditStatus::Running], true);
    }
}
