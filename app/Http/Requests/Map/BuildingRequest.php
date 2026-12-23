<?php

namespace App\Http\Requests\Map;

use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Rules\ValidShape;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BuildingRequest extends FormRequest
{
    use ReadsPlace;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(
        #[RouteParameter('campus')] ?Campus $campus = null,
        #[RouteParameter('building')] ?Building $building = null,
    ): array {
        $campus ??= $building->campus;

        return [
            'version' => [Rule::requiredIf($building !== null), 'date'],
            'shape' => [Rule::requiredIf($building === null), 'nullable', ValidShape::forBuilding($campus)],
            // Many buildings in OpenStreetMap have no name. Correcting their
            // outline shouldn't force someone to make one up.
            'name' => [Rule::requiredIf($building === null), 'nullable', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:20', Rule::unique('buildings')->where('campus_id', $campus->id)->ignore($building)],
            'other_names' => ['nullable', 'string', 'max:250'],
            'levels' => ['nullable', 'integer', 'between:1,60'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function details(): array
    {
        return $this->safe()->only(['name', 'code', 'other_names', 'levels']);
    }
}
