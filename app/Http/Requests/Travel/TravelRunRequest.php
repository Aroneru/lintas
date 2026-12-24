<?php

namespace App\Http\Requests\Travel;

use App\Travel\Enums\Mode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TravelRunRequest extends FormRequest
{
    use ForTwoZones;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'mode' => ['required', Rule::enum(Mode::class)],
            'started_at' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'before_or_equal:now', 'after:-5 years'],
            'minutes' => ['required', 'integer', 'between:1,300'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'started_at.before_or_equal' => __('travel.run_in_future'),
            'started_at.after' => __('travel.run_too_old'),
        ];
    }
}
