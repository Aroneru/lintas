<?php

namespace App\Http\Requests\Schedules;

use App\Academic\Enums\RoomType;
use App\Academic\GroupNames;
use App\Academic\LecturerNames;
use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Academic\RoomCodes;
use App\Scheduling\ClassData;
use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Enums\Delivery;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Scheduling\Models\ScheduleRules;
use App\Scheduling\WeekText;
use App\Support\Clock;
use App\Support\Text;
use App\Validation\Weeks;
use Closure;
use Illuminate\Container\Attributes\RouteParameter;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * A class from the form. It has to follow the same rules as one in a file, see
 * App\Scheduling\Import\ScheduleFileCheck. Only courses can be new here:
 * groups and lecturers have a page of their own.
 */
class ClassRequest extends FormRequest
{
    private GroupNames $groups;

    private LecturerNames $lecturers;

    private RoomCodes $rooms;

    /**
     * Rows that nobody filled in mean nothing. The others keep their number,
     * so a message stands at the right one.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Text::clean($this->input('code')),
            'course' => Text::clean($this->input('course')),
            'weeks' => Text::clean($this->input('weeks')),
            'room' => Text::clean($this->input('room')),
            'groups' => array_filter(array_map(Text::clean(...), $this->array('groups'))),
            'lecturers' => array_filter(array_map(fn (mixed $row): array => [
                'name' => Text::clean($row['name'] ?? null),
                'weeks' => Text::clean($row['weeks'] ?? null),
            ], $this->array('lecturers')), fn (array $row): bool => $row !== ['name' => '', 'weeks' => '']),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(#[RouteParameter('schedule')] Schedule $schedule, #[RouteParameter('class')] ?ClassSession $class = null): array
    {
        $this->groups = GroupNames::known($schedule->term);
        $this->lecturers = LecturerNames::known();
        $this->rooms = RoomCodes::inUse();

        return [
            'code' => ['required', 'string', 'max:20'],
            'course' => [Rule::requiredIf(fn (): bool => $this->knownCourse() === null), 'string', 'max:150'],
            'kind' => ['required', Rule::enum(ClassKind::class)],
            'units' => ['nullable', 'required_without:minutes', 'integer', 'between:1,12'],
            'minutes' => ['nullable', 'integer', 'between:1,1440'],
            'groups' => ['array', 'max:50'],
            'groups.*' => [$this->isKnownGroup(...)],
            'size' => ['nullable', 'integer', 'between:1,5000'],
            'lecturers' => ['array', 'max:50'],
            'lecturers.*.name' => ['required', $this->isKnownLecturer(...)],
            'lecturers.*.weeks' => [$this->hasClasses(...)],
            'weeks' => [$this->hasClasses(...)],
            'day' => ['nullable', 'required_with:start', 'integer', 'between:1,7'],
            'start' => ['nullable', 'required_with:day', 'date_format:H:i'],
            'delivery' => ['required', Rule::enum(Delivery::class)],
            'room' => ['exclude_unless:delivery,on_site', $this->isKnownRoom(...)],
            'zone_id' => ['exclude_unless:delivery,field', 'required', 'integer', Rule::exists('zones', 'id')],
            'room_types' => ['array'],
            'room_types.*' => [Rule::enum(RoomType::class)],
            'facilities' => ['array'],
            'facilities.*' => ['string', Rule::exists('facilities', 'name')],
            'version' => [Rule::requiredIf($class !== null), 'date'],
        ];
    }

    /**
     * What only makes sense together.
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $errors = $validator->errors();

            if ($this->filled('start') && ! $errors->hasAny(['kind', 'units', 'minutes', 'start'])
                && Clock::minutes($this->string('start')) + $this->minutes() > 1440) {
                $errors->add('start', __('schedules.cell_midnight'));
            }

            foreach ($this->array('lecturers') as $row => ['name' => $name, 'weeks' => $weeks]) {
                if (! $errors->hasAny(['weeks', "lecturers.{$row}.weeks"]) && ($this->weeks($weeks) & $this->weeks($this->input('weeks'))) === 0) {
                    $errors->add("lecturers.{$row}.weeks", __('schedules.cell_lecturer_never', ['name' => $name]));
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'units.required_without' => __('classes.units_or_minutes'),
            'day.required_with' => __('schedules.cell_day'),
            'start.required_with' => __('schedules.cell_start'),
            'lecturers.*.name.required' => __('classes.lecturer_name'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        // Elsewhere, "minutes" is how long a trip takes, and "facilities" is
        // what a room has.
        return ['minutes' => Str::lower(__('classes.minutes'))];
    }

    /**
     * Call this after NameLock::take(): someone else may just have added the
     * same course.
     */
    public function class(): ClassData
    {
        $isPlanned = $this->filled('day');
        $delivery = Delivery::from($this->input('delivery'));

        return new ClassData(
            course: $this->knownCourse() ?? new Course(['code' => $this->input('code'), 'name' => $this->input('course')]),
            kind: ClassKind::from($this->input('kind')),
            units: $this->filled('units') ? $this->integer('units') : null,
            minutes: $this->minutes(),
            size: $this->filled('size') ? $this->integer('size') : null,
            groups: $this->chosenGroups(),
            lecturers: $this->chosenLecturers(),
            day: $isPlanned ? $this->integer('day') : null,
            start: $isPlanned ? Clock::minutes($this->string('start')) : null,
            delivery: $delivery,
            roomId: $delivery === Delivery::OnSite ? $this->rooms->find($this->input('room')) : null,
            zoneId: $delivery === Delivery::Field ? $this->integer('zone_id') : null,
            roomTypes: array_values($this->array('room_types')),
            facilities: array_values($this->array('facilities')),
            weeks: $this->weeks($this->input('weeks')),
        );
    }

    private function knownCourse(): ?Course
    {
        return Course::whereRaw('upper(code) = upper(?)', [$this->input('code')])->first();
    }

    private function minutes(): int
    {
        return $this->filled('minutes')
            ? $this->integer('minutes')
            : ScheduleRules::current()->minutes(ClassKind::from($this->input('kind')), $this->integer('units'));
    }

    private function weeks(string $text): int
    {
        return $text === '' ? Weeks::ALL : (int) WeekText::read($text);
    }

    /** @return list<StudentGroup> Each of them once */
    private function chosenGroups(): array
    {
        $groups = [];
        foreach ($this->array('groups') as $name) {
            $group = $this->groups->named($name)[0];
            $groups[$group->id] = $group;
        }

        return array_values($groups);
    }

    /** @return list<array{Lecturer, int|null}> */
    private function chosenLecturers(): array
    {
        $lecturers = [];
        foreach ($this->array('lecturers') as ['name' => $name, 'weeks' => $weeks]) {
            $lecturers[] = [$this->lecturers->find($name)[0], $weeks === '' ? null : $this->weeks($weeks)];
        }

        return ClassData::eachOnce($lecturers);
    }

    private function isKnownGroup(string $attribute, string $name, Closure $fail): void
    {
        $found = $this->groups->named($name);

        if (count($found) > 1) {
            $fail(__('classes.group_which', ['name' => $name, 'count' => count($found), 'example' => $found[0]->label()]));
        } elseif ($found === []) {
            $similar = $this->groups->similar($name);
            $fail($similar === null
                ? __('classes.group_unknown', ['name' => $name])
                : __('classes.group_similar', ['name' => $name, 'similar' => $similar->label()]));
        }
    }

    private function isKnownLecturer(string $attribute, string $name, Closure $fail): void
    {
        $found = $this->lecturers->find($name);

        if (count($found) > 1) {
            $fail(__('schedules.cell_lecturer_twice', ['name' => $name, 'count' => count($found)]));
        } elseif ($found === []) {
            $similar = $this->lecturers->similar($name);
            $fail($similar === null
                ? __('classes.lecturer_unknown', ['name' => $name])
                : __('classes.lecturer_similar', ['name' => $name, 'similar' => $similar]));
        }
    }

    private function isKnownRoom(string $attribute, string $code, Closure $fail): void
    {
        if ($this->rooms->find($code) === null) {
            $similar = $this->rooms->similar($code);
            $fail($similar === null
                ? __('schedules.cell_room', ['code' => $code])
                : __('schedules.cell_room_similar', ['code' => $code, 'similar' => $similar]));
        }
    }

    private function hasClasses(string $attribute, string $weeks, Closure $fail): void
    {
        if (WeekText::read($weeks) === null) {
            $fail(__('schedules.cell_weeks'));
        }
    }
}
