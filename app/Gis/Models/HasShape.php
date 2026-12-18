<?php

namespace App\Gis\Models;

/**
 * For models with an outline in the column "shape".
 */
trait HasShape
{
    /**
     * The outline and its size for the change log. The size is measured on a
     * flat map in metres (UTM zone 48S), because degrees aren't a distance.
     *
     * @return array{shape: string, area_m2: int}
     */
    protected function recordedShape(): array
    {
        $row = static::query()->whereKey($this->getKey())->toBase()
            ->selectRaw('ST_AsGeoJSON(shape, 6) as shape, round(ST_Area(ST_Transform(shape, 32748))) as area_m2')
            ->first();

        return ['shape' => $row->shape, 'area_m2' => (int) $row->area_m2];
    }
}
