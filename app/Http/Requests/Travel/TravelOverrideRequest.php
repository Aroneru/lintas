<?php

namespace App\Http\Requests\Travel;

use App\Travel\Enums\Mode;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;

class TravelOverrideRequest extends FormRequest
{
    use ForTwoZones;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(#[RouteParameter('mode')] Mode $mode): array
    {
        return [
            'minutes' => ['required', 'integer', 'between:1,300'],
            // Traffic doesn't make a walk longer.
            'peak_minutes' => $mode === Mode::Walk
                ? ['prohibited']
                : ['nullable', 'integer', 'between:1,300', 'gte:minutes'],
            'reason' => ['required', 'string', 'max:200'],
            // Missing if the person saw no manual time.
            'version' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['peak_minutes.gte' => __('travel.peak_faster')];
    }
}
