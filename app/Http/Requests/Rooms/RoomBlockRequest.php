<?php

namespace App\Http\Requests\Rooms;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;

class RoomBlockRequest extends FormRequest
{
    /**
     * @return array<string, array<int, Closure|string>>
     */
    public function rules(): array
    {
        $notOver = function (string $attribute, string $value, Closure $fail): void {
            if (Date::parse($value)->isPast()) {
                $fail(__('rooms.block_past'));
            }
        };

        return [
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['bail', 'required', 'date_format:Y-m-d\TH:i', 'after:starts_at', $notOver],
            'reason' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['ends_at.after' => __('rooms.block_order')];
    }
}
