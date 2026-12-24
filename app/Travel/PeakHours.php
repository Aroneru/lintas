<?php

namespace App\Travel;

use App\Travel\Enums\Mode;
use Carbon\CarbonInterface;

/**
 * When traffic in Bogor is slow.
 */
final readonly class PeakHours
{
    /**
     * @param  list<int>  $days  From 1 for Monday to 7 for Sunday
     * @param  list<array{from: string, until: string}>  $periods  Such as 06:30 until 08:30. At 08:30 they are over
     */
    public function __construct(public array $days, public array $periods) {}

    /**
     * @param  int  $weekday  From 1 for Monday to 7 for Sunday
     * @param  int  $minute  Since midnight
     */
    public function includes(int $weekday, int $minute): bool
    {
        return in_array($weekday, $this->days, true) && array_any(
            $this->periods,
            fn (array $period): bool => $minute >= $this->minute($period['from']) && $minute < $this->minute($period['until']),
        );
    }

    /**
     * Whether a trip that starts then takes longer. Traffic doesn't make a
     * walk longer.
     */
    public function slow(Mode $mode, CarbonInterface $start): bool
    {
        return $mode !== Mode::Walk && $this->includes($start->dayOfWeekIso, $start->hour * 60 + $start->minute);
    }

    private function minute(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }
}
