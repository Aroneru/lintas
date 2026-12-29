<?php

namespace App\Http\Requests\Academic;

use App\Academic\Models\Term;
use App\Support\Text;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TermRequest extends FormRequest
{
    /**
     * Rows that nobody filled in mean nothing. The others keep their number,
     * so a message stands at the right one.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Text::clean($this->input('name')),
            'holidays' => array_filter(array_map(fn (mixed $holiday): array => [
                'date' => Text::clean($holiday['date'] ?? null),
                'name' => Text::clean($holiday['name'] ?? null),
                'replaced_on' => Text::clean($holiday['replaced_on'] ?? null),
            ], $this->array('holidays')), fn (array $holiday): bool => array_filter($holiday) !== []),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(#[RouteParameter('term')] ?Term $term = null): array
    {
        $date = ['bail', 'required', 'date_format:Y-m-d'];

        return [
            'name' => ['required', 'string', 'max:60', $this->isFree($term)],
            'starts_on' => $date,
            'midterm_from' => [...$date, 'after:starts_on'],
            'midterm_until' => [...$date, 'after_or_equal:midterm_from'],
            'finals_from' => [...$date, 'after:midterm_until'],
            'finals_until' => [...$date, 'after_or_equal:finals_from'],
            'holidays' => ['array', 'max:50'],
            'holidays.*.date' => [...$date, 'distinct', $this->isInTerm(...)],
            'holidays.*.name' => ['required', 'string', 'max:100'],
            'holidays.*.replaced_on' => ['bail', 'date_format:Y-m-d', 'distinct', $this->isInTerm(...), $this->isNoHoliday(...)],
            'version' => [Rule::requiredIf($term !== null), 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'holidays.*.date.distinct' => __('terms.date_twice'),
            'holidays.*.replaced_on.distinct' => __('terms.date_twice'),
        ];
    }

    /**
     * In the order of the calendar.
     *
     * @return list<array{date: string, name: string, replaced_on: string|null}>
     */
    public function holidays(): array
    {
        return array_values(collect($this->array('holidays'))
            ->map(fn (array $holiday): array => ['date' => $holiday['date'], 'name' => $holiday['name'], 'replaced_on' => $holiday['replaced_on'] ?: null])
            ->sortBy('date')
            ->all());
    }

    private function isFree(?Term $term): Closure
    {
        return function (string $attribute, string $name, Closure $fail) use ($term): void {
            if (Term::whereRaw('lower(name) = lower(?)', [$name])->whereKeyNot($term?->id)->exists()) {
                $fail(__('terms.name_taken'));
            }
        };
    }

    /**
     * From the Monday of the first week: if that is a holiday, the first day
     * with classes comes after it.
     */
    private function isInTerm(string $attribute, string $date, Closure $fail): void
    {
        if (! $this->isDate('starts_on') || ! $this->isDate('finals_until')) {
            return;
        }

        $monday = CarbonImmutable::parse($this->input('starts_on'))->startOfWeek()->toDateString();
        if ($date < $monday || $date > $this->input('finals_until')) {
            $fail(__('terms.date_outside'));
        }
    }

    private function isNoHoliday(string $attribute, string $date, Closure $fail): void
    {
        if (in_array($date, array_column($this->array('holidays'), 'date'), true)) {
            $fail(__('terms.replaced_on_holiday'));
        }
    }

    private function isDate(string $field): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', Text::clean($this->input($field))) === 1;
    }
}
