<?php

namespace App\Http\Requests\Academic;

use App\Academic\Models\StudentGroup;
use App\Support\Text;
use Closure;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GroupRequest extends FormRequest
{
    /** A group belongs to the class that its name says, such as "TPL A P1" to "TPL A". */
    public const string BY_NAME = 'auto';

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Text::clean($this->input('name'))]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(#[RouteParameter('group')] ?StudentGroup $group = null): array
    {
        $term = $group->term_id ?? $this->integer('term_id');

        return [
            // A group stays in its semester.
            'term_id' => $group === null ? ['required', 'integer', Rule::exists('terms', 'id')] : ['exclude'],
            'name' => ['bail', 'required', 'string', 'max:60', 'not_regex:/[,;]/', $this->isFree($term, $group)],
            'semester' => ['required', 'integer', 'between:1,14'],
            'parent' => ['nullable', Rule::in([self::BY_NAME, ...StudentGroup::where('term_id', $term)->pluck('id')])],
            'version' => [Rule::requiredIf($group !== null), 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.not_regex' => __('groups.name_signs')];
    }

    private function isFree(int $term, ?StudentGroup $group): Closure
    {
        return function (string $attribute, string $name, Closure $fail) use ($term, $group): void {
            $isTaken = StudentGroup::where(['term_id' => $term, 'semester' => $this->integer('semester')])
                ->whereRaw('upper(name) = upper(?)', [$name])
                ->whereKeyNot($group?->id)
                ->exists();

            if ($isTaken) {
                $fail(__('groups.name_taken', ['name' => $name, 'semester' => $this->integer('semester')]));
            }
        };
    }
}
