<?php

namespace App\Scheduling;

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Enums\Delivery;

/**
 * Everything someone can fill in about a class, whether it comes from a file,
 * the form or the seed data. The course, the groups and the lecturers can be
 * new ones that nobody has saved yet.
 */
final readonly class ClassData
{
    /**
     * @param  int|null  $units  SKS of this kind of class
     * @param  int|null  $size  How many students
     * @param  list<StudentGroup>  $groups
     * @param  list<array{Lecturer, int|null}>  $lecturers  With their weeks, or null for all weeks of the class
     * @param  int|null  $day  From 1 for Monday to 7 for Sunday. Null while it has no time yet
     * @param  int|null  $start  In minutes since midnight
     * @param  int|null  $zoneId  For classes in the field
     * @param  list<string>  $roomTypes  Empty for every type
     * @param  list<string>  $facilities  What the room must have
     * @param  int  $weeks  See App\Validation\Weeks
     */
    public function __construct(
        public Course $course,
        public ClassKind $kind,
        public ?int $units,
        public int $minutes,
        public ?int $size,
        public array $groups,
        public array $lecturers,
        public ?int $day,
        public ?int $start,
        public Delivery $delivery,
        public ?int $roomId,
        public ?int $zoneId,
        public array $roomTypes,
        public array $facilities,
        public int $weeks,
    ) {}

    /**
     * Someone who is there twice comes in the weeks of both.
     *
     * @param  list<array{Lecturer, int|null}>  $lecturers  With their weeks, or null for all weeks of the class
     * @return list<array{Lecturer, int|null}>
     */
    public static function eachOnce(array $lecturers): array
    {
        $once = [];
        foreach ($lecturers as [$lecturer, $weeks]) {
            $before = $once[spl_object_id($lecturer)] ?? [$lecturer, 0];
            $once[spl_object_id($lecturer)] = [$lecturer, $weeks === null || $before[1] === null ? null : $weeks | $before[1]];
        }

        return array_values($once);
    }

    /** @return array<string, mixed> All of it as plain values, to compare two of them */
    public function values(): array
    {
        return [
            ...get_object_vars($this),
            'course' => [$this->course->id, $this->course->code, $this->course->name],
            'groups' => array_map(fn (StudentGroup $group): array => [$group->id, $group->semester, $group->name], $this->groups),
            'lecturers' => array_map(fn (array $lecturer): array => [$lecturer[0]->id, $lecturer[0]->name, $lecturer[1]], $this->lecturers),
        ];
    }
}
