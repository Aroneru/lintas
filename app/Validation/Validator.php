<?php

namespace App\Validation;

/**
 * Decides whether a schedule is possible. The only place with these rules:
 * whatever a person or the solver plans, this has the last word (ADR 0002).
 *
 * It has no database and no clock. The same classes and facts always give the
 * same result, in the same order.
 */
final readonly class Validator
{
    private Groups $groups;

    public function __construct(private Facts $facts)
    {
        $this->groups = new Groups($facts->groups);
    }

    /**
     * @param  list<Session>  $classes
     * @return list<Violation>
     */
    public function violations(array $classes): array
    {
        $days = [];
        foreach ($classes as $class) {
            if ($class->day !== null) {
                $days[$class->day][] = $class;
            }
        }

        $violations = array_merge(
            ...array_map($this->fit(...), $classes),
            ...array_map($this->time(...), array_merge(...$days)),
            ...array_map($this->rooms(...), $days),
            ...array_map($this->people(...), $days),
        );
        usort($violations, fn (Violation $a, Violation $b): int => $this->order($a) <=> $this->order($b));

        return $violations;
    }

    /**
     * Whether a class fits its room, also if it has no time yet.
     *
     * @return list<Violation>
     */
    private function fit(Session $class): array
    {
        $room = $class->room === null ? null : $this->facts->rooms[$class->room];
        if ($room === null) {
            return [];
        }

        $broken = array_filter([
            $class->size > $room->seats ? Rule::RoomTooSmall : null,
            $class->types !== [] && ! in_array($room->type, $class->types, true) ? Rule::RoomWrongType : null,
            array_diff($class->facilities, $room->facilities) !== [] ? Rule::RoomLacksFacility : null,
            $room->closed ? Rule::RoomBlocked : null,
        ]);

        return array_values(array_map(fn (Rule $rule): Violation => new Violation($rule, $class, null, $class->weeks), $broken));
    }

    /**
     * Whether a class can be at its time, without looking at other classes.
     *
     * @return list<Violation>
     */
    private function time(Session $class): array
    {
        $violations = [];

        if (! in_array($class->day, $this->facts->days, true)) {
            $violations[] = new Violation(Rule::OutsideHours, $class, null, $class->weeks);
        } elseif ($class->start < $this->facts->opens || $class->end() > $this->facts->closes) {
            $violations[] = new Violation(Rule::OutsideHours, $class, null, $class->weeks, [$this->facts->opens, $this->facts->closes]);
        }

        array_push(
            $violations,
            ...$this->blocked(Rule::BreakTime, $class, $class->weeks, $this->facts->breaks),
            ...$this->blocked(Rule::RoomBlocked, $class, $class->weeks, $class->room === null ? [] : $this->facts->rooms[$class->room]->blocked),
        );

        // Lecturers who can't come at the same time are one problem together.
        $away = [];
        foreach ($class->lecturers as $lecturer => $weeks) {
            foreach ($this->blocked(Rule::LecturerUnavailable, $class, $class->weeks & $weeks, $this->facts->lecturers[$lecturer]) as $violation) {
                $away[] = [$violation, $lecturer];
            }
        }

        return [...$violations, ...$this->together(lecturers: $away)];
    }

    /**
     * @param  list<Block>  $blocks
     * @return list<Violation>
     */
    private function blocked(Rule $rule, Session $class, int $weeks, array $blocks): array
    {
        $violations = [];
        foreach ($blocks as $block) {
            $when = $block->weeksOf($class, $weeks);
            if ($when !== 0) {
                $violations[] = new Violation($rule, $class, null, $when, [$block->from, $block->until]);
            }
        }

        return $violations;
    }

    /**
     * Classes in the same room at the same time.
     *
     * @param  list<Session>  $classes  All on one day
     * @return list<Violation>
     */
    private function rooms(array $classes): array
    {
        $rooms = [];
        foreach ($classes as $class) {
            if ($class->room !== null) {
                $rooms[$class->room][] = $class;
            }
        }

        $violations = [];
        foreach ($rooms as $room) {
            usort($room, fn (Session $a, Session $b): int => [$a->start, $a->id] <=> [$b->start, $b->id]);

            foreach ($room as $index => $first) {
                foreach (array_slice($room, $index + 1) as $second) {
                    if ($second->start >= $first->end()) {
                        break;
                    }
                    if (($first->weeks & $second->weeks) !== 0) {
                        $violations[] = new Violation(
                            Rule::RoomOverlap, $first, $second, $first->weeks & $second->weeks, [$second->start, min($first->end(), $second->end())],
                        );
                    }
                }
            }
        }

        return $violations;
    }

    /**
     * Everything about lecturers and students who have more than one class.
     *
     * @param  list<Session>  $classes  All on one day
     * @return list<Violation>
     */
    private function people(array $classes): array
    {
        $lecturers = [];
        $groups = [];
        foreach ($classes as $class) {
            foreach ($class->lecturers as $lecturer => $weeks) {
                $lecturers[$lecturer][] = [$class, $class->weeks & $weeks];
            }
            foreach ($this->groups->parts($class->groups) as $group) {
                $groups[$group][] = [$class, $class->weeks];
            }
        }

        return $this->together(
            $this->each(Rule::GroupOverlap, $groups),
            $this->each(Rule::LecturerOverlap, $lecturers),
        );
    }

    /**
     * What is wrong for each person.
     *
     * @param  array<int, list<array{Session, int}>>  $people  Their classes, with the weeks in which they come
     * @return list<array{Violation, int}>
     */
    private function each(Rule $overlap, array $people): array
    {
        $violations = [];
        foreach ($people as $person => $classes) {
            foreach (count($classes) < 2 ? [] : $this->split($classes) as $weeks) {
                $mine = array_values(array_filter($classes, fn (array $class): bool => ($class[1] & $weeks) !== 0));

                foreach (new PersonDay($this->facts, $overlap, array_column($mine, 0), $weeks)->violations() as $violation) {
                    $violations[] = [$violation, $person];
                }
            }
        }

        return $violations;
    }

    /**
     * The weeks, in parts during which someone always has the same classes.
     * Most people have the same day every week, and then it is one part.
     *
     * @param  list<array{Session, int}>  $classes
     * @return list<int>
     */
    private function split(array $classes): array
    {
        $parts = [Weeks::ALL];
        foreach ($classes as [, $weeks]) {
            $split = [];
            foreach ($parts as $part) {
                array_push($split, ...array_filter([$part & $weeks, $part & ~$weeks]));
            }
            $parts = $split;
        }

        return $parts;
    }

    /**
     * One violation for everyone who has the same problem in the same weeks.
     *
     * @param  list<array{Violation, int}>  $groups  With the smallest group that it affects
     * @param  list<array{Violation, int}>  $lecturers
     * @return list<Violation>
     */
    private function together(array $groups = [], array $lecturers = []): array
    {
        /** @var array<string, array{Violation, array<string, int>}> $problems */
        $problems = [];
        foreach (['group' => $groups, 'lecturer' => $lecturers] as $kind => $affected) {
            foreach ($affected as [$violation, $person]) {
                $key = implode(' ', [
                    $violation->rule->value, $violation->first->id, $violation->second?->id,
                    implode('-', $violation->period ?? []), $violation->trip, $violation->buffer, $violation->peak,
                ]);
                $problems[$key] ??= [$violation, []];
                $problems[$key][1]["{$kind} {$person}"] = ($problems[$key][1]["{$kind} {$person}"] ?? 0) | $violation->weeks;
            }
        }

        $violations = [];
        foreach ($problems as [$violation, $weeksOf]) {
            $people = [];
            foreach ($weeksOf as $who => $weeks) {
                [$kind, $person] = explode(' ', $who);
                $people[$weeks][$kind][] = (int) $person;
            }

            foreach ($people as $weeks => $who) {
                $lecturers = $who['lecturer'] ?? [];
                sort($lecturers);

                $violations[] = new Violation(
                    $violation->rule, $violation->first, $violation->second, $weeks,
                    $violation->period, $violation->trip, $violation->buffer, $violation->peak,
                    $this->groups->together($who['group'] ?? []), $lecturers,
                );
            }
        }

        return $violations;
    }

    /**
     * By rule, and then by time.
     *
     * @return list<int>
     */
    private function order(Violation $violation): array
    {
        return [
            (int) array_search($violation->rule, Rule::cases(), true),
            (int) $violation->first->day,
            $violation->first->start,
            $violation->first->id,
            $violation->second->start ?? 0,
            $violation->second->id ?? 0,
            $violation->period[0] ?? 0,
            $violation->weeks,
            $violation->period[1] ?? 0,
            $violation->groups[0] ?? 0,
            $violation->lecturers[0] ?? 0,
        ];
    }
}
