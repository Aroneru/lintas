<?php

namespace App\Http\Requests\Academic;

use App\Academic\Models\Lecturer;
use App\Support\Text;
use Closure;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class LecturerRequest extends FormRequest
{
    /**
     * Rows that nobody filled in mean nothing. The others keep their number,
     * so a message stands at the right one.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Text::clean($this->input('name')),
            'code' => Text::clean($this->input('code')),
            'times' => array_filter($this->array('times'), fn (mixed $time): bool => is_array($time) && array_filter($time) !== []),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(#[RouteParameter('lecturer')] ?Lecturer $lecturer = null): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'not_regex:/;/'],
            'code' => ['string', 'max:20', $this->isFree($lecturer)],
            'term_id' => ['nullable', Rule::requiredIf($this->array('times') !== []), 'integer', Rule::exists('terms', 'id')],
            'times' => ['array', 'max:50'],
            'times.*.day' => ['required', 'integer', 'between:1,7'],
            'times.*.from' => ['required', 'date_format:H:i'],
            'times.*.until' => ['bail', 'required', 'date_format:H:i', 'after:times.*.from'],
            'version' => [Rule::requiredIf($lecturer !== null), 'date'],
        ];
    }

    /**
     * People with the same name need a code, or nobody could say which of them
     * teaches a class.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(#[RouteParameter('lecturer')] ?Lecturer $lecturer = null): array
    {
        return [function (Validator $validator) use ($lecturer): void {
            $name = $this->input('name');
            $others = Lecturer::whereRaw('upper(name) = upper(?)', [$name])->whereKeyNot($lecturer?->id)->pluck('code');

            if ($others->isNotEmpty() && $this->input('code') === '') {
                $validator->errors()->add('code', __('lecturers.same_name', ['name' => $name]));
            } elseif ($others->contains(null)) {
                $validator->errors()->add('name', __('lecturers.other_without_code', ['name' => $name]));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.not_regex' => __('lecturers.name_signs'),
            'times.*.until.after' => __('common.end_after_start'),
        ];
    }

    /**
     * @return array{name: string, code: string|null}
     */
    public function lecturer(): array
    {
        return ['name' => $this->input('name'), 'code' => $this->input('code') ?: null];
    }

    /**
     * @return list<array{day: int, from: string, until: string}>
     */
    public function times(): array
    {
        return array_values(array_map(fn (array $time): array => [
            'day' => (int) $time['day'], 'from' => $time['from'], 'until' => $time['until'],
        ], $this->array('times')));
    }

    private function isFree(?Lecturer $lecturer): Closure
    {
        return function (string $attribute, string $code, Closure $fail) use ($lecturer): void {
            $owner = Lecturer::whereRaw('upper(code) = upper(?)', [$code])->whereKeyNot($lecturer?->id)->value('name');

            if ($owner !== null) {
                $fail(__('lecturers.code_taken', ['code' => $code, 'name' => $owner]));
            }
        };
    }
}
