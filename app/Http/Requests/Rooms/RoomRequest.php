<?php

namespace App\Http\Requests\Rooms;

use App\Academic\Models\Room;
use App\Academic\RoomData;
use App\Support\Text;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoomRequest extends FormRequest
{
    /**
     * Known facilities are checkboxes. New ones and other codes are typed,
     * with commas between them.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Text::clean($this->input('code')),
            'facilities' => [...$this->array('facilities'), ...Text::split($this->input('other_facilities'))],
            'aliases' => Text::split($this->input('aliases')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(#[RouteParameter('room')] ?Room $room = null): array
    {
        return [
            ...RoomData::rules(),
            'version' => [Rule::requiredIf($room !== null), 'date'],
        ];
    }

    public function room(): RoomData
    {
        return RoomData::from($this->validated());
    }
}
