<?php

namespace App\Http\Requests\Map;

use App\Gis\Models\Campus;
use App\Gis\Rules\ValidShape;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CampusShapeRequest extends FormRequest
{
    use ReadsPlace;

    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(#[RouteParameter('campus')] Campus $campus): array
    {
        return [
            'version' => ['required', 'date'],
            'shape' => ['required', ValidShape::forArea($campus)],
        ];
    }
}
