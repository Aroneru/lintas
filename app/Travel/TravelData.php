<?php

namespace App\Travel;

use App\Gis\Enums\Region;
use App\Gis\Models\Zone;
use App\Travel\Enums\Mode;
use App\Travel\Enums\Origin;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Travel times in the form that pages and files need. An instance keeps what it
 * loaded, so every request needs a new one.
 *
 * A cell has the minutes, the way to travel, and how we know.
 *
 * @phpstan-type Cell array{int, Mode, Origin}|null
 * @phpstan-type TripRow array{mode: Mode, origin: Origin, minutes: int, other_way: bool, parts: non-empty-list<Part>}
 */
class TravelData
{
    private const string LICENSE = 'ODbL 1.0, © OpenStreetMap contributors';

    private ?TravelMatrix $matrix = null;

    /** @var Collection<int, Zone>|null */
    private ?Collection $zones = null;

    public function __construct(private LoadTravelMatrix $loadMatrix, private ReferencePoints $points) {}

    /**
     * All places to travel between. A campus that isn't divided has one zone
     * without a code.
     *
     * @return list<array{name: string, region: Region, zones: list<array{id: int, code: string|null, name: string}>}>
     */
    public function campuses(): array
    {
        return array_values($this->zones()
            ->groupBy('campus_id')
            ->map(fn (Collection $zones): array => [
                ...$zones->firstOrFail()->campus->only(['name', 'region']),
                'zones' => array_values($zones->map(fn (Zone $zone): array => [
                    'id' => $zone->id,
                    'code' => $this->code($zone),
                    'name' => $zone->name,
                ])->all()),
            ])
            ->all());
    }

    /**
     * How much time there must be between two classes, for each region where
     * people travel. Rows and columns are in the same order as in campuses().
     *
     * @return list<array{region: string, normal: list<list<Cell>>, peak: list<list<Cell>>}>
     */
    public function tables(): array
    {
        return array_values($this->zones()
            ->groupBy(fn (Zone $zone): string => $zone->campus->region->value)
            ->filter(fn (Collection $zones): bool => $zones->count() > 1)
            ->map(fn (Collection $zones, string $region): array => [
                'region' => $region,
                'normal' => $this->table($zones, peak: false),
                'peak' => $this->table($zones, peak: true),
            ])
            ->all());
    }

    /**
     * @return array{minutes: int, buffer: int, trip: TripRow}|null
     */
    public function gap(Zone $from, Zone $to, bool $peak): ?array
    {
        $gap = $this->matrix()->gap($from->id, $to->id, $peak);

        return $gap === null ? null : [
            'minutes' => $gap->minutes(),
            'buffer' => $gap->buffer,
            'trip' => $this->describe($gap->trip),
        ];
    }

    /**
     * Every way to travel, also those that nobody knows a time for.
     *
     * @return list<array{mode: Mode, normal: TripRow|null, peak: TripRow|null}>
     */
    public function modes(Zone $from, Zone $to): array
    {
        if (! $from->reaches($to)) {
            return [];
        }

        $trip = function (Mode $mode, bool $peak) use ($from, $to): ?array {
            $trip = $this->matrix()->trip($from->id, $to->id, $mode, $peak);

            return $trip === null ? null : $this->describe($trip);
        };

        return array_map(fn (Mode $mode): array => [
            'mode' => $mode,
            'normal' => $trip($mode, false),
            'peak' => $trip($mode, true),
        ], Mode::cases());
    }

    /**
     * What someone still has to do: enter times, or calculate routes again.
     *
     * @return array{missing: list<array{int, int}>, outdated: list<int>} Pairs of zones, and zones
     */
    public function problems(): array
    {
        return ['missing' => $this->matrix()->missing(), 'outdated' => $this->points->outdated()];
    }

    /**
     * For everyone who wants to use the times somewhere else. Nothing about
     * the people who entered them.
     *
     * @return iterable<array<string, string|int|null>>
     */
    public function export(): iterable
    {
        foreach ($this->zones() as $from) {
            foreach ($this->zones() as $to) {
                foreach ($this->modes($from, $to) as ['mode' => $mode, 'normal' => $normal, 'peak' => $peak]) {
                    if ($normal === null && $peak === null) {
                        continue;
                    }

                    yield [
                        'from_campus' => $from->campus->shortName(),
                        'from_zone' => $this->code($from),
                        'to_campus' => $to->campus->shortName(),
                        'to_zone' => $this->code($to),
                        'mode' => $mode->value,
                        'minutes' => $normal['minutes'] ?? null,
                        'origin' => $normal['origin']->value ?? null,
                        'peak_minutes' => $peak['minutes'] ?? null,
                        'peak_origin' => $peak['origin']->value ?? null,
                        'license' => self::LICENSE,
                    ];
                }
            }
        }
    }

    /**
     * Changes together with anything that the tables show.
     */
    public function version(): string
    {
        $parts = array_map(
            fn (string $table): string => "(select concat(count(*), ' ', max(updated_at)) from {$table})",
            ['campuses', 'zones', 'travel_runs', 'travel_overrides', 'travel_settings'],
        );

        return DB::scalar("select md5(concat_ws('/', (select max(calculated_at) from travel_points), ".implode(', ', $parts).'))');
    }

    private function matrix(): TravelMatrix
    {
        return $this->matrix ??= $this->loadMatrix->handle();
    }

    /**
     * @return Collection<int, Zone>
     */
    private function zones(): Collection
    {
        return $this->zones ??= Zone::query()
            ->join('campuses', 'campuses.id', '=', 'zones.campus_id')
            ->orderBy('campuses.sort_order')
            ->orderBy('zones.code')
            ->with('campus:id,name,region')
            ->get(['zones.id', 'zones.campus_id', 'zones.code', 'zones.name']);
    }

    private function code(Zone $zone): ?string
    {
        return $zone->code === Zone::WHOLE_CAMPUS ? null : $zone->code;
    }

    /**
     * @param  Collection<int, Zone>  $zones
     * @return list<list<Cell>>
     */
    private function table(Collection $zones, bool $peak): array
    {
        $ids = array_values($zones->modelKeys());

        return array_map(fn (int $from): array => array_map(function (int $to) use ($from, $peak): ?array {
            $gap = $this->matrix()->gap($from, $to, $peak);

            return $gap === null ? null : [$gap->minutes(), $gap->trip->mode, $gap->trip->origin];
        }, $ids), $ids);
    }

    /**
     * @return TripRow
     */
    private function describe(Trip $trip): array
    {
        return [
            'mode' => $trip->mode,
            'origin' => $trip->origin,
            'minutes' => $trip->minutes(),
            'other_way' => $trip->otherWay,
            'parts' => $trip->parts,
        ];
    }
}
