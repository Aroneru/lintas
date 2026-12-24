<?php

namespace App\Travel;

use App\Travel\Enums\Origin;
use App\Travel\Enums\PartKind;

/**
 * What people entered for one way and one mode: minutes from door to door,
 * outside peak hours, in peak hours, or both.
 */
final readonly class EnteredTime
{
    public function __construct(public Origin $origin, public ?int $normal, public ?int $peak) {}

    /**
     * Nothing if nobody knows. Whoever only knows how long it takes outside
     * peak hours, gets the extra time that Lintas calculated for them.
     *
     * @return list<Part>
     */
    public function parts(bool $peak, int $peakExtra): array
    {
        if ($peak && $this->peak !== null) {
            return [new Part(PartKind::Trip, $this->peak)];
        }

        if ($this->normal === null) {
            return [];
        }

        $trip = new Part(PartKind::Trip, $this->normal);

        return $peak && $peakExtra > 0 ? [$trip, new Part(PartKind::Peak, $peakExtra)] : [$trip];
    }

    /**
     * From several runs, the one in the middle counts. One red light or one
     * lucky day then changes little.
     *
     * @param  list<int>  $normal  Minutes of each run outside peak hours
     * @param  list<int>  $peak  Minutes of each run in peak hours
     */
    public static function measured(array $normal, array $peak): self
    {
        return new self(Origin::Measured, self::median($normal), self::median($peak));
    }

    /**
     * @param  list<int>  $minutes
     */
    private static function median(array $minutes): ?int
    {
        if ($minutes === []) {
            return null;
        }

        sort($minutes);
        $last = count($minutes) - 1;

        return (int) ceil(($minutes[intdiv($last, 2)] + $minutes[intdiv($last + 1, 2)]) / 2);
    }
}
