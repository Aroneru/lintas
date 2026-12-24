<?php

namespace App\Travel;

use App\Gis\Enums\Region;
use App\Travel\Enums\Mode;
use App\Travel\Enums\Origin;
use App\Travel\Enums\PartKind;
use App\Travel\Models\TravelRoute;
use App\Travel\Models\TravelSettings;
use App\Travel\Routing\Network;

/**
 * How long people need from any zone to any other. Everything comes from
 * outside, so the same input always gives the same minutes.
 *
 * A value that someone set by hand counts before a measured one, and that
 * before a calculated one. A pair without any value gives null. It never
 * counts as zero.
 *
 * @phpstan-import-type Step from TravelRoute
 */
final readonly class TravelMatrix
{
    /**
     * @param  array<int, array{campus: int, region: Region}>  $zones
     * @param  array<int, array<int, array<string, list<Step>>>>  $routes  From zone, to zone, network
     * @param  array<int, array<int, array<string, list<EnteredTime>>>>  $entered  From zone, to zone, mode. The first one counts most
     */
    public function __construct(
        private array $zones,
        private array $routes,
        private array $entered,
        private TravelSettings $settings,
    ) {}

    /**
     * How much time there must be between a class in one zone and the next in
     * another, for people who take the fastest way that everyone has.
     */
    public function gap(int $from, int $to, bool $peak): ?RequiredGap
    {
        $fastest = null;
        foreach (Mode::cases() as $mode) {
            $trip = $mode->setsLimit() ? $this->trip($from, $to, $mode, $peak) : null;

            if ($trip !== null && ($fastest === null || $trip->minutes() < $fastest->minutes())) {
                $fastest = $trip;
            }
        }

        if ($fastest === null) {
            return null;
        }

        $sameCampus = $this->zones[$from]['campus'] === $this->zones[$to]['campus'];

        return new RequiredGap($fastest, $sameCampus ? $this->settings->buffer_within : $this->settings->buffer_between);
    }

    public function trip(int $from, int $to, Mode $mode, bool $peak): ?Trip
    {
        if ($from === $to) {
            return $mode === Mode::Walk
                ? new Trip($mode, Origin::Computed, [new Part(PartKind::Within, $this->settings->same_zone_minutes)])
                : null;
        }

        $computed = $this->computed($from, $to, $mode, $peak);
        $values = $this->values($from, $to, $mode);

        foreach ($values as [$time, $otherWay]) {
            $parts = $time->parts($peak, $this->peakExtra($from, $to, $mode));

            if ($parts !== []) {
                return new Trip($mode, $time->origin, $parts, $otherWay);
            }
        }

        // Someone only went there in peak hours. Outside them it can't take longer.
        foreach ($values as [$time, $otherWay]) {
            if ($time->peak !== null && ($computed === null || $time->peak < $computed->minutes())) {
                return new Trip($mode, $time->origin, [new Part(PartKind::Trip, $time->peak)], $otherWay);
            }
        }

        return $computed;
    }

    /**
     * Zones of one region that have no value between them. Between regions
     * nobody travels from one class to the next.
     *
     * @return list<array{int, int}>
     */
    public function missing(): array
    {
        $missing = [];
        foreach ($this->zones as $from => $here) {
            foreach ($this->zones as $to => $there) {
                if ($here['region'] === $there['region'] && $this->gap($from, $to, peak: false) === null) {
                    $missing[] = [$from, $to];
                }
            }
        }

        return $missing;
    }

    /**
     * The values that people entered, the most important first, and whether
     * they are for the other direction. A walk is as long on the way back, so
     * it also counts there. A ride isn't, because of one-way streets.
     *
     * @return list<array{EnteredTime, bool}>
     */
    private function values(int $from, int $to, Mode $mode): array
    {
        $here = $this->entered[$from][$to][$mode->value] ?? [];
        $back = $mode === Mode::Walk ? $this->entered[$to][$from][$mode->value] ?? [] : [];

        return [
            ...array_map(fn (EnteredTime $time): array => [$time, false], $here),
            ...array_map(fn (EnteredTime $time): array => [$time, true], $back),
        ];
    }

    private function computed(int $from, int $to, Mode $mode, bool $peak): ?Trip
    {
        $parts = [];
        foreach ($this->steps($from, $to, $mode->network()) as $step) {
            if ($step['by'] === 'walk') {
                $parts[] = [PartKind::Walk, $step['metres'] / 1000 / $this->settings->walk_kmh * 60, $step['to']];
            } else {
                $parts[] = [PartKind::Pickup, $this->settings->pickup_minutes, null];
                $parts[] = [PartKind::Ride, $step['seconds'] / 60 * $mode->slowness(), $step['to']];
            }
        }

        if ($parts === []) {
            return null;
        }

        $extra = $peak ? $this->peakExtra($from, $to, $mode) : 0;

        return new Trip($mode, Origin::Computed, array_map(
            fn (array $part, int $minutes): Part => new Part($part[0], $minutes + ($part[0] === PartKind::Ride ? $extra : 0), $part[2]),
            $parts,
            $this->rounded(array_column($parts, 1)),
        ));
    }

    /**
     * How much longer it takes in peak hours. All vehicles are stuck in the
     * same traffic, also a bus whose own route nobody knows.
     */
    private function peakExtra(int $from, int $to, Mode $mode): int
    {
        if ($mode === Mode::Walk) {
            return 0;
        }

        $metres = array_sum(array_column(
            array_filter($this->steps($from, $to, Network::Ride), fn (array $step): bool => $step['by'] === 'ride'),
            'metres',
        ));

        return (int) round($metres / 1000 * $this->settings->peak_minutes_per_km);
    }

    /**
     * @return list<Step>
     */
    private function steps(int $from, int $to, ?Network $network): array
    {
        return $this->routes[$from][$to][$network?->value] ?? [];
    }

    /**
     * Whole minutes for each part. The total is rounded up, and the parts add
     * up to it: those with the largest rest get the minutes that are left.
     *
     * @param  non-empty-list<float|int>  $exact
     * @return non-empty-list<int>
     */
    private function rounded(array $exact): array
    {
        $whole = array_map(fn (float|int $minutes): int => (int) floor($minutes), $exact);
        $rests = array_map(fn (float|int $minutes, int $floor): float => $minutes - $floor, $exact, $whole);
        arsort($rests);

        // Sums of fractions can end in .0000001, and that isn't a minute more.
        $left = (int) ceil(round(array_sum($exact), 6)) - array_sum($whole);

        foreach (array_slice(array_keys($rests), 0, $left) as $index) {
            $whole[$index]++;
        }

        return array_values($whole);
    }
}
