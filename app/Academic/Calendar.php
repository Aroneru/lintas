<?php

namespace App\Academic;

use App\Academic\Models\Term;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Which classes meet on which date of a semester.
 *
 * A schedule repeats every week, but weeks have holidays. IPB plans 7 class
 * days for every weekday before UTS and 7 after it, and sometimes lets the
 * classes of a holiday meet on another day. So week 3 of a Monday class is the
 * third day on which Monday's classes meet, and not a week of the calendar.
 */
final readonly class Calendar
{
    /** Class days of each weekday in one half of a semester. */
    private const HALF = 7;

    /** The number of the first week after UTS. */
    private const SECOND_HALF = 9;

    /**
     * @param  array<string, array{week: int, weekday: int}>  $classes  By date
     */
    private function __construct(private array $classes) {}

    public static function for(Term $term): self
    {
        $holidays = $term->holidays->keyBy(fn ($holiday): string => $holiday->date->toDateString());
        $madeUp = $term->holidays->whereNotNull('replaced_on')
            ->mapWithKeys(fn ($holiday): array => [(string) $holiday->replaced_on?->toDateString() => $holiday->date->dayOfWeekIso]);

        $classes = [];
        foreach ([[1, $term->starts_on, $term->midterm_from], [self::SECOND_HALF, $term->midterm_until->addDay(), $term->finals_from]] as [$firstWeek, $from, $until]) {
            $met = array_fill(1, 7, 0);

            for ($date = $from; $date < $until; $date = $date->addDay()) {
                $day = $date->toDateString();
                $weekday = $madeUp[$day] ?? $date->dayOfWeekIso;

                if (! $holidays->has($day) && $met[$weekday] < self::HALF) {
                    $classes[$day] = ['week' => $firstWeek + $met[$weekday]++, 'weekday' => $weekday];
                }
            }
        }

        return new self($classes);
    }

    /**
     * The week and weekday whose classes meet on a date, or null if there are
     * none.
     *
     * @return array{week: int, weekday: int}|null
     */
    public function classesOn(DateTimeInterface $date): ?array
    {
        return $this->classes[$date->format('Y-m-d')] ?? null;
    }

    /** Null if that week fell out, because nobody made up for a holiday. */
    public function date(int $week, int $weekday): ?CarbonImmutable
    {
        $day = array_search(['week' => $week, 'weekday' => $weekday], $this->classes, true);

        return $day === false ? null : CarbonImmutable::parse($day);
    }
}
