<?php

namespace App\Travel\Routing;

use Carbon\CarbonImmutable;

/**
 * OSRM's answer to how far it is from some places to others. Null means that
 * there is no way, or that a place isn't near any street or path.
 */
final readonly class Table
{
    /** A place further than this from everything isn't on the map. */
    private const int REACH_IN_METRES = 250;

    /**
     * @param  array{sources: list<array{distance: float}>, destinations: list<array{distance: float}>, distances: list<list<float|null>>, durations: list<list<float|null>>, data_version?: string}  $answer
     */
    public function __construct(private array $answer) {}

    /**
     * With the few metres from both places to the nearest street or path.
     */
    public function metres(int $from, int $to): ?float
    {
        $metres = $this->answer['distances'][$from][$to];
        $beside = [$this->answer['sources'][$from]['distance'], $this->answer['destinations'][$to]['distance']];

        return $metres === null || max($beside) > self::REACH_IN_METRES ? null : $metres + array_sum($beside);
    }

    /**
     * Without those few metres.
     */
    public function seconds(int $from, int $to): ?float
    {
        return $this->metres($from, $to) === null ? null : $this->answer['durations'][$from][$to];
    }

    /**
     * When the streets and paths come from.
     */
    public function mapDate(): ?CarbonImmutable
    {
        $date = $this->answer['data_version'] ?? '';

        return $date === '' ? null : CarbonImmutable::parse($date)->timezone(config('app.timezone'));
    }
}
