<?php

namespace App\Scheduling;

use App\Gis\Models\Zone;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\AuditViolation;
use App\Validation\Rule;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The moves in a schedule that don't work, as lines on a map: one for two
 * campuses, or for two zones of the same campus. Both directions share a line.
 *
 * @phpstan-type Place array{name: string, short: string, at: array{float, float}}
 * @phpstan-type Line array{
 *     key: string,
 *     between: array{Place, Place},
 *     levels: array{broken: int, tight: int, unknown: int},
 *     shortfall: int|null,
 *     far: bool,
 * }
 */
class MoveData
{
    /** "c1-c4" is between two campuses, "z12-z15" between two zones. */
    private const string KEY = '/^(?<kind>[cz])(?<one>\d{1,18})-\k<kind>(?<other>\d{1,18})$/D';

    public function __construct(private readonly AuditData $audits) {}

    /**
     * The worst line first.
     *
     * @return list<Line>
     */
    public function lines(Audit $result): array
    {
        $moves = $this->moves($result)->toBase()
            ->whereNotNull(['from_zone_id', 'to_zone_id'])
            ->groupBy('from_zone_id', 'to_zone_id')
            ->select(['from_zone_id', 'to_zone_id'])
            ->selectRaw(<<<'SQL'
                count(*) filter (where level = 'broken') as broken,
                count(*) filter (where level = 'tight') as tight,
                count(*) filter (where level = 'unknown') as unknown,
                max(shortfall) as shortfall
                SQL)
            ->get();
        $zones = $this->zones($moves->flatMap(fn (object $move): array => [$move->from_zone_id, $move->to_zone_id])->unique()->all());

        $lines = [];
        foreach ($moves as $move) {
            $line = $this->line($zones->findOrFail($move->from_zone_id), $zones->findOrFail($move->to_zone_id));
            ['levels' => $levels, 'shortfall' => $shortfall] = $lines[$line['key']] ?? $line;
            $lines[$line['key']] = [
                ...$line,
                'levels' => [
                    'broken' => $levels['broken'] + $move->broken,
                    'tight' => $levels['tight'] + $move->tight,
                    'unknown' => $levels['unknown'] + $move->unknown,
                ],
                'shortfall' => max($shortfall, $move->shortfall),
            ];
        }

        usort($lines, fn (array $a, array $b): int => $this->weight($b) <=> $this->weight($a));

        return $lines;
    }

    /** How many moves have no line, because one of their buildings is in no zone. */
    public function undrawn(Audit $result): int
    {
        return $this->moves($result)
            ->where(fn (Builder $query) => $query->whereNull('from_zone_id')->orWhereNull('to_zone_id'))
            ->count();
    }

    /**
     * The problems on one line. Null if there are none, or no such line.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>|null
     */
    public function problems(Audit $result, string $line): ?LengthAwarePaginator
    {
        if (! preg_match(self::KEY, $line, $places)) {
            return null;
        }

        $zones = fn (string $id): array => $places['kind'] === 'z'
            ? [(int) $id]
            : Zone::where('campus_id', $id)->pluck('id')->all();
        [$one, $other] = [$zones($places['one']), $zones($places['other'])];

        $problems = $this->audits->page($this->moves($result)->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->whereIn('from_zone_id', $one)->whereIn('to_zone_id', $other))
            ->orWhere(fn (Builder $query) => $query->whereIn('from_zone_id', $other)->whereIn('to_zone_id', $one))));

        return $problems->total() === 0 ? null : $problems;
    }

    /** @return Builder<AuditViolation> */
    private function moves(Audit $result): Builder
    {
        return AuditViolation::where('audit_id', $result->id)
            ->whereIn('rule', array_filter(Rule::cases(), fn (Rule $rule): bool => $rule->isMove()));
    }

    /**
     * With a point inside each of them, and one inside their campus.
     *
     * @param  array<int, int>  $ids
     * @return Collection<int, Zone>
     */
    private function zones(array $ids): Collection
    {
        return Zone::query()
            ->join('campuses', 'campuses.id', '=', 'zones.campus_id')
            ->with('campus:id,name,region')
            ->select(['zones.id', 'zones.campus_id', 'zones.code'])
            ->selectRaw('ST_PointOnSurface(zones.shape) as spot, ST_PointOnSurface(campuses.shape) as campus_spot')
            ->withCasts(['spot' => Point::class, 'campus_spot' => Point::class])
            ->findMany($ids);
    }

    /**
     * A line without any moves yet. It starts at the place that is older in
     * our data, so the way back is on the same one.
     *
     * @return Line
     */
    private function line(Zone $from, Zone $to): array
    {
        $isInside = $from->campus_id === $to->campus_id;
        [$one, $other] = collect([$from, $to])->sortBy($isInside ? 'id' : 'campus_id')->values()->all();

        return [
            'key' => $isInside ? "z{$one->id}-z{$other->id}" : "c{$one->campus_id}-c{$other->campus_id}",
            'between' => $isInside ? [$this->zone($one), $this->zone($other)] : [$this->campus($one), $this->campus($other)],
            'levels' => ['broken' => 0, 'tight' => 0, 'unknown' => 0],
            'shortfall' => null,
            'far' => $one->campus->region !== $other->campus->region,
        ];
    }

    /**
     * How bad a line is: first its worst move, and then how many there are.
     *
     * @param  Line  $line
     * @return list<int|null>
     */
    private function weight(array $line): array
    {
        ['broken' => $broken, 'tight' => $tight] = $line['levels'];

        return [$broken > 0 ? 2 : ($tight > 0 ? 1 : 0), array_sum($line['levels']), $broken, $line['shortfall']];
    }

    /** @return Place */
    private function zone(Zone $zone): array
    {
        return [
            'name' => $zone->label(),
            // Close to the name of its campus this is enough.
            'short' => $zone->code === Zone::WHOLE_CAMPUS ? $zone->label() : $zone->code,
            'at' => $this->at($zone->getAttribute('spot')),
        ];
    }

    /** @return Place */
    private function campus(Zone $zone): array
    {
        $name = $zone->campus->shortName();

        return ['name' => $name, 'short' => $name, 'at' => $this->at($zone->getAttribute('campus_spot'))];
    }

    /**
     * To the metre.
     *
     * @return array{float, float}
     */
    private function at(Point $spot): array
    {
        return [round($spot->getLatitude(), 5), round($spot->getLongitude(), 5)];
    }
}
