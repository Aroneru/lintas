<?php

namespace App\Gis\Rules;

use App\Gis\Models\Campus;
use App\Gis\Outline;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;

/**
 * Says what is wrong with an outline in words that help to fix it.
 */
final readonly class ValidShape implements ValidationRule
{
    public const MAX_POINTS = 2000;

    private const MIN_SQUARE_METRES = 4;

    private function __construct(private Campus $campus, private int $maxHectares) {}

    public static function forBuilding(Campus $campus): self
    {
        return new self($campus, 10);
    }

    /** For a zone, or for the outline of the campus itself. */
    public static function forArea(Campus $campus): self
    {
        return new self($campus, 1000);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $outline = Outline::fromGeoJson($value);

        if ($outline === null) {
            $fail('shapes.incomplete')->translate();

            return;
        }

        $points = $outline->points();

        if (count($points) > self::MAX_POINTS) {
            $fail('shapes.too_many_points')->translate([
                'count' => $this->number(count($points)),
                'max' => $this->number(self::MAX_POINTS),
            ]);

            return;
        }

        if (! $this->inIndonesia($points)) {
            $swapped = $this->inIndonesia(array_map(array_reverse(...), $points));
            $fail($swapped ? 'shapes.swapped' : 'shapes.outside_indonesia')->translate();

            return;
        }

        $this->checkOnTheMap($outline, $fail);
    }

    private function checkOnTheMap(Outline $outline, Closure $fail): void
    {
        // The size is measured in UTM zone 48S (32748), a flat map in metres.
        $drawn = DB::selectOne(<<<'SQL'
            select
                checked.valid,
                checked.reason,
                ST_X(checked.location) as longitude,
                ST_Y(checked.location) as latitude,
                case when checked.valid then ST_Area(ST_Transform(drawn.shape, 32748)) end as area,
                case when checked.valid then ST_Intersects(drawn.shape, campuses.shape) end as touches
            from (select ST_GeomFromGeoJSON(?::text) as shape) as drawn
            cross join lateral ST_IsValidDetail(drawn.shape) as checked
            cross join campuses
            where campuses.id = ?
            SQL, [$outline->toGeoJson(), $this->campus->id]);

        if (! $drawn->valid) {
            $longitude = round($drawn->longitude, 6);
            $latitude = round($drawn->latitude, 6);
            $crosses = str_contains($drawn->reason, 'elf-intersection');

            $fail($crosses ? 'shapes.crosses' : 'shapes.broken')->translate(['place' => "[{$longitude}, {$latitude}]"]);
            // For the page, which marks this place on the map.
            $fail('shape_at', "{$longitude},{$latitude}");
        } elseif (! $drawn->touches) {
            $fail('shapes.outside_campus')->translate(['campus' => $this->campus->name]);
        } elseif ($drawn->area < self::MIN_SQUARE_METRES) {
            $fail('shapes.too_small')->translate([
                'area' => $this->number($drawn->area),
                'min' => $this->number(self::MIN_SQUARE_METRES),
            ]);
        } elseif ($drawn->area > $this->maxHectares * 10_000) {
            $fail('shapes.too_large')->translate([
                'area' => $this->number($drawn->area / 10_000),
                'max' => $this->number($this->maxHectares),
            ]);
        }
    }

    /**
     * @param  list<array{float, float}>  $points
     */
    private function inIndonesia(array $points): bool
    {
        return array_all($points, fn (array $point): bool => $point[0] >= 95 && $point[0] <= 141.1 && $point[1] >= -11.1 && $point[1] <= 6.1);
    }

    private function number(float|int $number): string
    {
        return (string) Number::format($number, maxPrecision: 1, locale: app()->getLocale());
    }
}
