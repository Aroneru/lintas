<?php

namespace App\Http\Requests\Map;

use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Gis\Rules\ValidShape;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ZoneRequest extends FormRequest
{
    use ReadsPlace;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(
        #[RouteParameter('campus')] ?Campus $campus = null,
        #[RouteParameter('zone')] ?Zone $zone = null,
    ): array {
        $campus ??= $zone->campus;

        return [
            'version' => [Rule::requiredIf($zone !== null), 'date'],
            'shape' => [Rule::requiredIf($zone === null), 'nullable', ValidShape::forArea($campus)],
            'code' => ['required', 'string', 'max:20', Rule::unique('zones')->where('campus_id', $campus->id)->ignore($zone)],
            'name' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->safe()->only(['code', 'name']);
    }
}
