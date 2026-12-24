<?php

namespace Tests\Unit\Validation;

use App\Validation\Facts;
use App\Validation\Session;
use App\Validation\Weeks;

/**
 * The rules about two classes once more, written as plainly as possible: look
 * at every week, every room and person, every two classes, and every minute.
 * Much too slow for real use, but easy to check against the plan. The
 * validator has to find the same.
 */
final readonly class SlowValidator
{
    public function __construct(private Facts $facts) {}

    /**
     * @param  list<Session>  $sessions
     * @return list<string> Sorted
     */
    public function violations(array $sessions): array
    {
        $people = [];
        foreach (Weeks::list(Weeks::ALL) as $week) {
            foreach (array_keys($this->facts->rooms) as $room) {
                foreach ($this->pairs($this->during($week, $sessions, fn (Session $class): bool => $class->room === $room)) as [$first, $second]) {
                    if ($this->overlap($first, $second)) {
                        $people[$this->describe('ROOM_OVERLAP', $first, $second, $this->shared($first, $second))]['room'][] = $week;
                    }
                }
            }

            foreach (array_keys($this->facts->lecturers) as $lecturer) {
                $mine = $this->during($week, $sessions, fn (Session $class): bool => (($class->lecturers[$lecturer] ?? 0) >> $week & 1) === 1);
                foreach ($this->day('LECTURER_OVERLAP', $mine) as $found) {
                    $people[$found]["lecturer {$lecturer}"][] = $week;
                }
            }

            foreach ($this->students() as $student => $groups) {
                $mine = $this->during($week, $sessions, fn (Session $class): bool => array_intersect($class->groups, $groups) !== []);
                foreach ($this->day('GROUP_OVERLAP', $mine) as $found) {
                    $people[$found]["student {$student}"][] = $week;
                }
            }
        }

        $violations = [];
        foreach ($people as $found => $weeksOf) {
            $together = [];
            foreach ($weeksOf as $who => $weeks) {
                $together[implode(',', $weeks)][] = $who;
            }

            foreach ($together as $weeks => $who) {
                $violations[] = "{$found} for {$this->names($who)} in {$weeks}";
            }
        }
        sort($violations);

        return $violations;
    }

    /**
     * One student of every kind, as all groups that this student is in. A
     * group with other groups in it has no students outside them, unless
     * there is only one.
     *
     * @return array<int, list<int>>
     */
    private function students(): array
    {
        $students = [];
        foreach (array_keys($this->facts->groups) as $group) {
            if (count($this->parts($group)) < 2) {
                $students[$group] = [$group];
                for ($parent = $this->facts->groups[$group]; $parent !== null; $parent = $this->facts->groups[$parent]) {
                    $students[$group][] = $parent;
                }
            }
        }

        return $students;
    }

    /** @return list<int> */
    private function parts(int $group): array
    {
        return array_keys($this->facts->groups, $group, true);
    }

    /**
     * Every student as the largest of their groups that is affected as a
     * whole, or otherwise as their own group.
     *
     * @param  list<string>  $who
     */
    private function names(array $who): string
    {
        $students = $this->students();
        $affected = fn (int $group): bool => array_all(
            array_filter($students, fn (array $groups): bool => in_array($group, $groups, true)),
            fn (array $groups, int $student): bool => in_array("student {$student}", $who, true),
        );

        $names = array_filter($who, fn (string $name): bool => ! str_starts_with($name, 'student'));
        foreach ($students as $student => $groups) {
            if (in_array("student {$student}", $who, true)) {
                $names[] = 'group '.(array_last(array_filter($groups, $affected)) ?? $student);
            }
        }
        $names = array_unique($names);
        sort($names);

        return implode(', ', $names);
    }

    /**
     * What is wrong for one person in one week.
     *
     * @param  list<Session>  $mine
     * @return list<string>
     */
    private function day(string $overlap, array $mine): array
    {
        $found = [];
        foreach ($this->pairs($mine) as [$first, $second]) {
            if ($this->overlap($first, $second)) {
                $found[] = $this->describe($overlap, $first, $second, $this->shared($first, $second));

                if ($this->region($first) !== null && $this->region($second) !== null && $this->region($first) !== $this->region($second)) {
                    $found[] = $this->describe('REGION_SAME_DAY', $first, $second, null);
                }

                continue;
            }

            $between = fn (Session $class): bool => $class->day === $first->day && $class->start >= $first->end() && $class->end() <= $second->start;
            $free = $this->free($first, $second, $mine);

            if ($this->region($first) !== null && $this->region($second) !== null && $this->region($first) !== $this->region($second)) {
                if (! array_any($mine, fn (Session $class): bool => $this->region($class) !== null && $between($class))) {
                    $found[] = $this->describe('REGION_SAME_DAY', $first, $second, $this->longest($free));
                }

                continue;
            }

            if (array_any($mine, fn (Session $class): bool => ! $class->online && $between($class))) {
                continue;
            }

            $found = [...$found, ...$this->travel($first, $second, $free)];
        }

        return $found;
    }

    /**
     * @param  non-empty-list<array{int, int}>  $free
     * @return list<string>
     */
    private function travel(Session $first, Session $second, array $free): array
    {
        if ($this->region($first) === null || $this->region($second) === null || ($first->room !== null && $first->room === $second->room)) {
            return [];
        }

        $from = $this->zone($first);
        $to = $this->zone($second);
        if ($from === null || $to === null || ! isset($this->facts->trips[$from][$to])) {
            return [$this->describe('TRAVEL_UNKNOWN', $first, $second, $this->longest($free))];
        }

        $best = null;
        foreach ($free as [$start, $end]) {
            $peak = in_array($first->day, $this->facts->peakDays, true)
                && array_any($this->facts->peakPeriods, fn (array $period): bool => $start >= $period[0] && $start < $period[1]);
            [$trip, $buffer, $onFoot] = ($peak ? $this->facts->peakTrips : $this->facts->trips)[$from][$to];
            $missing = $trip + $buffer - ($end - $start);

            if ($best === null || $missing < $best['missing']) {
                $best = ['missing' => $missing, 'period' => [$start, $end], 'trip' => $trip, 'onFoot' => $onFoot, 'needed' => "{$trip}+{$buffer}".($peak ? ' peak' : '')];
            }
        }

        $found = [];
        if ($best['missing'] > 0) {
            $found[] = $this->describe('TRAVEL_TOO_SHORT', $first, $second, $best['period'], $best['needed']);
        }
        if ($best['onFoot'] && $best['trip'] > $this->facts->longestWalk && $this->facts->zones[$from] === $this->facts->zones[$to]) {
            $found[] = $this->describe('LONG_WALK', $first, $second, $best['period'], $best['needed']);
        }

        return $found;
    }

    /**
     * The times between two classes when a person isn't in an online class.
     *
     * @param  list<Session>  $mine
     * @return non-empty-list<array{int, int}>
     */
    private function free(Session $first, Session $second, array $mine): array
    {
        $free = [];
        $start = null;
        for ($minute = $first->end(); $minute <= $second->start; $minute++) {
            $busy = $minute === $second->start || array_any(
                $mine,
                fn (Session $class): bool => $class->online && $class->day === $first->day && $class->start <= $minute && $minute < $class->end(),
            );

            if (! $busy) {
                $start ??= $minute;
            } elseif ($start !== null) {
                $free[] = [$start, $minute];
                $start = null;
            }
        }

        return $free === [] ? [[$first->end(), $first->end()]] : $free;
    }

    /**
     * @param  non-empty-list<array{int, int}>  $free
     * @return array{int, int}
     */
    private function longest(array $free): array
    {
        return array_reduce($free, fn (?array $best, array $time): array => $best === null || $time[1] - $time[0] > $best[1] - $best[0] ? $time : $best);
    }

    /**
     * @param  list<Session>  $sessions
     * @return list<Session>
     */
    private function during(int $week, array $sessions, callable $mine): array
    {
        return array_values(array_filter(
            $sessions,
            fn (Session $class): bool => $class->day !== null && ($class->weeks >> $week & 1) === 1 && $mine($class),
        ));
    }

    /**
     * Every two classes on one day, the earlier one first.
     *
     * @param  list<Session>  $sessions
     * @return list<array{Session, Session}>
     */
    private function pairs(array $sessions): array
    {
        $pairs = [];
        foreach ($sessions as $first) {
            foreach ($sessions as $second) {
                if ($first->day === $second->day && [$first->start, $first->id] < [$second->start, $second->id]) {
                    $pairs[] = [$first, $second];
                }
            }
        }

        return $pairs;
    }

    private function overlap(Session $first, Session $second): bool
    {
        return $second->start < $first->end();
    }

    /** @return array{int, int} */
    private function shared(Session $first, Session $second): array
    {
        return [$second->start, min($first->end(), $second->end())];
    }

    private function zone(Session $class): ?int
    {
        return $class->room === null ? $class->zone : $this->facts->rooms[$class->room]->zone;
    }

    private function region(Session $class): ?string
    {
        $campus = $class->room !== null ? $this->facts->rooms[$class->room]->campus : ($class->zone === null ? null : $this->facts->zones[$class->zone]);

        return $class->online || $campus === null ? null : $this->facts->regions[$campus];
    }

    /**
     * @param  array{int, int}|null  $period
     */
    private function describe(string $rule, Session $first, Session $second, ?array $period, string $needed = ''): string
    {
        return "{$rule} {$first->id}-{$second->id} ".($period === null ? 'all day' : implode('-', $period)).($needed === '' ? '' : " needs {$needed}");
    }
}
