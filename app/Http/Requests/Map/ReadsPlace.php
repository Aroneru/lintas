<?php

namespace App\Http\Requests\Map;

use App\Gis\Outline;
use Clickbar\Magellan\Data\Geometries\MultiPolygon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * What the forms for campuses, zones and buildings have in common.
 *
 * @mixin FormRequest
 */
trait ReadsPlace
{
    /**
     * Codes are on signs and in room codes, so they are always in capitals.
     */
    protected function prepareForValidation(): void
    {
        $texts = array_map(
            fn (string $text): string => Str::squish($text),
            array_filter($this->only(['name', 'code', 'other_names']), is_string(...)),
        );

        if (isset($texts['code'])) {
            $texts['code'] = Str::upper($texts['code']);
        }

        $this->merge($texts);
    }

    /**
     * The outline, or null if it stays as it is.
     */
    public function shape(): ?MultiPolygon
    {
        return Outline::fromGeoJson($this->validated('shape'))?->toShape();
    }
}
