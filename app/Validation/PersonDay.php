<?php

namespace App\Validation;

/**
 * The classes that one person goes to on one day, and whether that is
 * possible: no two at the same time, and enough time to get from one to the
 * next.
 */
final readonly class PersonDay
{
    /** @var list<Session> In the order in which they start */
    private array $classes;

    /**
     * @param  list<Session>  $classes  All in the same weeks
     * @param  Rule  $overlap  What it is called when two are at the same time
     */
    public function __construct(private Facts $facts, private Rule $overlap, array $classes, private int $weeks)
    {
        usort($classes, fn (Session $a, Session $b): int => [$a->start, $a->id] <=> [$b->start, $b->id]);
        $this->classes = $classes;
    }

    /** @return list<Violation> */
    public function violations(): array
    {
        $violations = $this->overlaps();

        // Nobody travels to an online class, and nobody travels during one.
        $onSite = array_values(array_filter($this->classes, fn (Session $class): bool => ! $class->online));
        foreach ($this->neighbours($onSite) as [$first, $second]) {
            array_push($violations, ...$this->travel($first, $second));
        }

        // A class without a place doesn't hide that the others are too far apart.
        $placed = array_values(array_filter($onSite, fn (Session $class): bool => $this->facts->region($class) !== null));
        foreach ($this->neighbours($placed) as [$first, $second]) {
            if ($this->facts->region($first) !== $this->facts->region($second)) {
                $violations[] = $this->move(Rule::RegionSameDay, $first, $second, $this->bestTime($first, $second));
            }
        }

        return $violations;
    }

    /** @return list<Violation> */
    private function overlaps(): array
    {
        $violations = [];
        foreach ($this->classes as $index => $first) {
            foreach (array_slice($this->classes, $index + 1) as $second) {
                if ($second->start >= $first->end()) {
                    break;
                }

                $violations[] = new Violation($this->overlap, $first, $second, $this->weeks, [$second->start, min($first->end(), $second->end())]);

                $here = $this->facts->region($first);
                $there = $this->facts->region($second);
                if ($here !== null && $there !== null && $here !== $there) {
                    $violations[] = new Violation(Rule::RegionSameDay, $first, $second, $this->weeks);
                }
            }
        }

        return $violations;
    }

    /**
     * Every two classes of which one ends before the other starts, without a
     * third class that fits between them.
     *
     * @param  list<Session>  $classes
     * @return list<array{Session, Session}>
     */
    private function neighbours(array $classes): array
    {
        $neighbours = [];
        foreach ($classes as $second) {
            $before = array_filter($classes, fn (Session $class): bool => $class->end() <= $second->start);
            $latest = array_reduce($before, fn (int $latest, Session $class): int => max($latest, $class->start), 0);

            foreach ($before as $first) {
                if ($first->end() > $latest) {
                    $neighbours[] = [$first, $second];
                }
            }
        }

        return $neighbours;
    }

    /** @return list<Violation> */
    private function travel(Session $first, Session $second): array
    {
        $here = $this->facts->campus($first);
        $there = $this->facts->campus($second);

        if ($here === null || $there === null
            || $this->facts->regions[$here] !== $this->facts->regions[$there]
            || ($first->room !== null && $first->room === $second->room)
        ) {
            return [];
        }

        $from = $this->facts->zone($first);
        $to = $this->facts->zone($second);
        $best = $this->bestTime($first, $second, $from, $to);
        if ($best['trip'] === null) {
            return [$this->move(Rule::TravelUnknown, $first, $second, $best)];
        }

        [$minutes, $buffer, $onFoot] = $best['trip'];
        $violations = [];
        if ($minutes + $buffer > $best['period'][1] - $best['period'][0]) {
            $violations[] = $this->move(Rule::TravelTooShort, $first, $second, $best);
        }
        if ($onFoot && $here === $there && $minutes > $this->facts->longestWalk) {
            $violations[] = $this->move(Rule::LongWalk, $first, $second, $best);
        }

        return $violations;
    }

    /**
     * The free time between two classes in which the trip fits best. Without
     * a known trip, it is the longest one.
     *
     * @return array{period: array{int, int}, peak: bool, trip: array{int, int, bool}|null}
     */
    private function bestTime(Session $first, Session $second, ?int $from = null, ?int $to = null): array
    {
        $best = null;
        $least = PHP_INT_MAX;

        foreach ($this->freeTimes($first->end(), $second->start) as $period) {
            $peak = $this->facts->isPeak((int) $first->day, $period[0]);
            $trip = $from === null || $to === null ? null : $this->facts->trip($from, $to, $peak);
            $missing = ($trip === null ? 0 : $trip[0] + $trip[1]) - ($period[1] - $period[0]);

            if ($best === null || $missing < $least) {
                $best = ['period' => $period, 'peak' => $peak, 'trip' => $trip];
                $least = $missing;
            }
        }

        return $best;
    }

    /**
     * When this person has no online class between two times.
     *
     * @return non-empty-list<array{int, int}>
     */
    private function freeTimes(int $from, int $until): array
    {
        $free = [];
        $start = $from;
        foreach ($this->classes as $class) {
            if ($class->online && $class->meets($from, $until)) {
                if ($class->start > $start) {
                    $free[] = [$start, $class->start];
                }
                $start = max($start, $class->end());
            }
        }

        if ($until > $start) {
            $free[] = [$start, $until];
        }

        return $free === [] ? [[$from, $from]] : $free;
    }

    /**
     * @param  array{period: array{int, int}, peak: bool, trip: array{int, int, bool}|null}  $time
     */
    private function move(Rule $rule, Session $first, Session $second, array $time): Violation
    {
        return new Violation($rule, $first, $second, $this->weeks, $time['period'], $time['trip'][0] ?? null, $time['trip'][1] ?? null, $time['peak']);
    }
}
