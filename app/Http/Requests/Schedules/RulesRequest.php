<?php

namespace App\Http\Requests\Schedules;

use App\Support\Text;
use Illuminate\Foundation\Http\FormRequest;

class RulesRequest extends FormRequest
{
    /**
     * Browsers leave out checkboxes that nobody ticked, and lists without
     * rows. No breaks at all is a choice like any other.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'days' => $this->array('days'),
            'breaks' => array_map(fn (mixed $break): array => [
                'name' => Text::clean($break['name'] ?? null),
                'days' => $break['days'] ?? [],
                'from' => $break['from'] ?? null,
                'until' => $break['until'] ?? null,
                'active' => filter_var($break['active'] ?? false, FILTER_VALIDATE_BOOL),
            ], $this->array('breaks')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $perUnit = ['required', 'integer', 'between:10,240'];

        return [
            'days' => ['required', 'array'],
            'days.*' => ['integer', 'between:1,7'],
            'opens' => ['required', 'date_format:H:i'],
            'closes' => ['bail', 'required', 'date_format:H:i', 'after:opens'],
            'lecture_minutes' => $perUnit,
            'practical_minutes' => $perUnit,
            'recitation_minutes' => $perUnit,
            'longest_walk' => ['required', 'integer', 'between:1,120'],
            'breaks' => ['array', 'max:20'],
            'breaks.*.name' => ['required', 'string', 'max:60'],
            'breaks.*.days' => ['required', 'array'],
            'breaks.*.days.*' => ['integer', 'between:1,7'],
            'breaks.*.from' => ['required', 'date_format:H:i'],
            'breaks.*.until' => ['bail', 'required', 'date_format:H:i', 'after:breaks.*.from'],
            'version' => ['required', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'closes.after' => __('common.end_after_start'),
            'breaks.*.until.after' => __('common.end_after_start'),
        ];
    }

    /**
     * Days in the order of the week, so they read well everywhere.
     *
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return [
            ...$this->safe(['opens', 'closes', 'lecture_minutes', 'practical_minutes', 'recitation_minutes', 'longest_walk']),
            'days' => $this->week($this->array('days')),
            'breaks' => array_map(fn (array $break): array => [...$break, 'days' => $this->week($break['days'])], array_values($this->array('breaks'))),
        ];
    }

    /**
     * @param  array<array-key, int|string>  $days
     * @return list<int>
     */
    private function week(array $days): array
    {
        $days = array_values(array_unique(array_map(intval(...), $days)));
        sort($days);

        return $days;
    }
}
