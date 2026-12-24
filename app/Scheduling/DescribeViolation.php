<?php

namespace App\Scheduling;

use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Scheduling\Models\ClassSession;
use App\Support\Clock;
use App\Validation\Rule;
use App\Validation\Session;
use App\Validation\Violation;

/**
 * Turns a violation into a row of audit_violations. It copies everything that
 * people need to understand it, except the names of lecturers. Groups have
 * their name and semester.
 *
 * @phpstan-type Group array{string, int|null}
 * @phpstan-type Side array{
 *     code: string,
 *     course: string,
 *     kind: string,
 *     groups: list<Group>,
 *     size: int|null,
 *     day: int|null,
 *     start: int|null,
 *     minutes: int,
 *     online: bool,
 *     room: string|null,
 *     place: string|null,
 * }
 */
final class DescribeViolation
{
    /** @var array<int, Side> By id. Many classes have more than one problem */
    private array $sides = [];

    /** @var array<string, array<string, mixed>|null> */
    private array $trips = [];

    public function __construct(private readonly AuditInput $input) {}

    /**
     * @return array<string, mixed>
     */
    public function row(Violation $violation): array
    {
        $first = $this->side($violation->first);
        $second = $violation->second === null ? null : $this->side($violation->second);
        $groups = $this->groups($violation->groups);
        $isMove = $violation->second !== null && $violation->rule->isMove();

        return [
            'rule' => $violation->rule->value,
            'level' => $violation->level()->value,
            'first_class_id' => $violation->first->id,
            'second_class_id' => $violation->second?->id,
            'from_zone_id' => $isMove ? $this->input->facts->zone($violation->first) : null,
            'to_zone_id' => $isMove ? $this->input->facts->zone($violation->second) : null,
            'weeks' => $violation->weeks,
            'gap' => $violation->gap(),
            'trip' => $violation->trip,
            'buffer' => $violation->buffer,
            'shortfall' => $violation->shortfall(),
            'details' => [
                'first' => $first,
                'second' => $second,
                'groups' => $groups,
                'lecturers' => $violation->lecturers,
                'period' => $violation->period,
                'peak' => $violation->peak,
                'trip' => $this->trip($violation),
                ...$this->reason($violation),
            ],
            'search' => implode(' ', array_unique(array_filter([
                $first['code'], $first['course'], $first['room'], $first['place'],
                $second['code'] ?? null, $second['course'] ?? null, $second['room'] ?? null, $second['place'] ?? null,
                ...array_column([...$first['groups'], ...$second['groups'] ?? [], ...$groups], 0),
            ]))),
        ];
    }

    /** @return Side */
    private function side(Session $session): array
    {
        if (isset($this->sides[$session->id])) {
            return $this->sides[$session->id];
        }

        $class = $this->class($session);
        $building = $class->room?->building;

        return $this->sides[$session->id] = [
            'code' => $class->course->code,
            'course' => $class->course->name,
            'kind' => $class->kind->value,
            'groups' => $this->groups($session->groups),
            'size' => $class->size,
            'day' => $class->day,
            'start' => $class->start_minute,
            'minutes' => $class->minutes,
            'online' => $session->online,
            'room' => $class->room?->code,
            'place' => $building === null ? $this->place($class->zone, $class->zone?->campus) : $this->place($building->zone, $building->campus),
        ];
    }

    /** Such as "Dramaga FEM", or only "Dramaga" if nobody knows the zone. */
    private function place(?Zone $zone, ?Campus $campus): ?string
    {
        return $zone === null || $campus === null ? $campus?->shortName() : $zone->setRelation('campus', $campus)->label();
    }

    /**
     * In the same order as everywhere: by semester and name.
     *
     * @param  list<int>  $ids
     * @return list<Group>
     */
    private function groups(array $ids): array
    {
        $groups = array_map(fn (int $id): array => [$this->input->groups[$id]->name, $this->input->groups[$id]->semester], $ids);
        usort($groups, fn (array $a, array $b): int => [$a[1], $a[0]] <=> [$b[1], $b[0]]);

        return $groups;
    }

    /**
     * The trip with its parts, and how we know them.
     *
     * @return array<string, mixed>|null
     */
    private function trip(Violation $violation): ?array
    {
        if ($violation->second === null || $violation->trip === null) {
            return null;
        }

        $from = (int) $this->input->facts->zone($violation->first);
        $to = (int) $this->input->facts->zone($violation->second);

        return $this->trips["{$from} {$to} {$violation->peak}"]
            ??= $this->input->travel->gap($from, $to, $violation->peak)?->trip->describe();
    }

    /**
     * What a rule compared the class with, if that isn't in the classes.
     *
     * @return array<string, mixed>
     */
    private function reason(Violation $violation): array
    {
        $class = $this->class($violation->first);

        return match ($violation->rule) {
            Rule::RoomTooSmall => ['seats' => $class->room?->capacity],
            Rule::RoomWrongType => ['room_type' => $class->room?->type->value, 'needs' => $class->room_types],
            Rule::RoomLacksFacility => ['needs' => array_values(array_diff(
                array_intersect_key($this->input->facilities, array_flip($violation->first->facilities)),
                $class->room?->facilities->pluck('name')->all() ?? [],
            ))],
            // Without a time, the whole room is closed.
            Rule::RoomBlocked => $violation->period === null ? ['closed' => $class->room?->status->value] : [],
            Rule::BreakTime => ['break' => $this->break($violation)],
            Rule::LongWalk => ['longest_walk' => $this->input->rules->longest_walk],
            default => [],
        };
    }

    private function break(Violation $violation): ?string
    {
        $break = array_find($this->input->rules->breaks, fn (array $break): bool => $break['active']
            && in_array($violation->first->day, $break['days'], true)
            && [Clock::minutes($break['from']), Clock::minutes($break['until'])] === $violation->period);

        return $break['name'] ?? null;
    }

    private function class(Session $session): ClassSession
    {
        return $this->input->classes[$session->id];
    }
}
