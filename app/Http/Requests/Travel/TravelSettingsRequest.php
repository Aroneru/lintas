<?php

namespace App\Http\Requests\Travel;

use Illuminate\Foundation\Http\FormRequest;

class TravelSettingsRequest extends FormRequest
{
    /**
     * Browsers leave out checkboxes that nobody ticked, and lists without
     * rows. No peak hours at all is a choice like any other.
     */
    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing(['peak_days' => [], 'peak_periods' => []]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $minutes = ['required', 'integer', 'between:0,60'];

        return [
            'walk_kmh' => ['required', 'numeric', 'decimal:0,1', 'between:1,7'],
            'pickup_minutes' => $minutes,
            'same_zone_minutes' => $minutes,
            'buffer_within' => $minutes,
            'buffer_between' => $minutes,
            'peak_minutes_per_km' => ['required', 'numeric', 'decimal:0,1', 'between:0,20'],
            'peak_days' => ['array'],
            'peak_days.*' => ['integer', 'between:1,7', 'distinct'],
            'peak_periods' => ['array', 'max:10'],
            'peak_periods.*.from' => ['required', 'date_format:H:i'],
            'peak_periods.*.until' => ['bail', 'required', 'date_format:H:i', 'after:peak_periods.*.from'],
            'version' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['peak_periods.*.until.after' => __('common.end_after_start')];
    }

    /**
     * Days and periods in the order of the week and the day, so they read well
     * everywhere.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $values = $this->safe();

        return [
            ...$values->except('version'),
            'peak_days' => $values->collect('peak_days')->map(fn (int|string $day): int => (int) $day)->sort()->values()->all(),
            'peak_periods' => $values->collect('peak_periods')->sortBy('from')->values()->all(),
        ];
    }
}
