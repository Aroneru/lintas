<?php

namespace App\Validation;

/**
 * Everything that decides whether a schedule is possible, besides the classes
 * themselves. Only numbers, so the editor and the solver can get the same.
 */
final readonly class Facts
{
    /**
     * @param  list<int>  $days  With classes, from 1 for Monday to 7 for Sunday
     * @param  int  $opens  In minutes since midnight, as all times here
     * @param  list<Block>  $breaks
     * @param  int  $longestWalk  In minutes, between two classes on one campus
     * @param  array<int, string>  $regions  Of each campus. Nobody can be in two on one day
     * @param  array<int, int>  $zones  The campus of each zone
     * @param  array<int, RoomFacts>  $rooms
     * @param  array<int, int|null>  $groups  The group that each one is a part of
     * @param  array<int, list<Block>>  $lecturers  When each one can't teach
     * @param  list<int>  $peakDays
     * @param  list<array{int, int}>  $peakPeriods  When one ends, traffic is normal again
     * @param  array<int, array<int, array{int, int, bool}>>  $trips  From zone, to zone: the trip and the buffer in minutes, and whether people walk
     * @param  array<int, array<int, array{int, int, bool}>>  $peakTrips  The same for trips that start in peak hours
     */
    public function __construct(
        public array $days,
        public int $opens,
        public int $closes,
        public array $breaks,
        public int $longestWalk,
        public array $regions,
        public array $zones,
        public array $rooms,
        public array $groups,
        public array $lecturers,
        public array $peakDays,
        public array $peakPeriods,
        public array $trips,
        public array $peakTrips,
    ) {}

    public function isPeak(int $day, int $minute): bool
    {
        return in_array($day, $this->peakDays, true)
            && array_any($this->peakPeriods, fn (array $period): bool => $minute >= $period[0] && $minute < $period[1]);
    }

    /**
     * @return array{int, int, bool}|null Null if nobody knows how long it takes
     */
    public function trip(int $from, int $to, bool $peak): ?array
    {
        return ($peak ? $this->peakTrips : $this->trips)[$from][$to] ?? null;
    }

    public function campus(Session $class): ?int
    {
        return match (true) {
            $class->online => null,
            $class->room !== null => $this->rooms[$class->room]->campus,
            $class->zone !== null => $this->zones[$class->zone],
            default => null,
        };
    }

    public function zone(Session $class): ?int
    {
        return $class->room === null ? $class->zone : $this->rooms[$class->room]->zone;
    }

    /** Null for a class that is online, or that has no place yet. */
    public function region(Session $class): ?string
    {
        $campus = $this->campus($class);

        return $campus === null ? null : $this->regions[$campus];
    }
}
