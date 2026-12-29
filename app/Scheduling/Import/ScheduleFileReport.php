<?php

namespace App\Scheduling\Import;

use App\Scheduling\ClassData;
use App\Scheduling\Enums\Delivery;

/**
 * What would happen if a file was saved now.
 */
final readonly class ScheduleFileReport
{
    /**
     * @param  list<ScheduleFileRow>  $rows
     * @param  FileNames  $names  With the courses, groups and lecturers that are new
     * @param  list<string>  $newFacilities
     * @param  array<int, list<string>>  $notes  By line. Hints that nobody has to follow
     */
    public function __construct(
        public array $rows,
        public FileNames $names,
        public array $newFacilities,
        public array $notes,
    ) {}

    /** @return list<ScheduleFileRow> The lines that are wrong */
    public function refused(): array
    {
        return array_values(array_filter($this->rows, fn (ScheduleFileRow $row): bool => $row->class === null));
    }

    /** @return list<ClassData> */
    public function classes(): array
    {
        return array_values(array_filter(array_map(fn (ScheduleFileRow $row): ?ClassData => $row->class, $this->rows)));
    }

    /**
     * How many classes don't say enough to find all problems, as the audit
     * counts them.
     *
     * @return array{time: int, room: int, size: int, groups: int, lecturers: int}
     */
    public function unchecked(): array
    {
        $count = fn (callable $isMissing): int => count(array_filter($this->classes(), $isMissing));

        return [
            'time' => $count(fn (ClassData $class): bool => $class->day === null),
            'room' => $count(fn (ClassData $class): bool => $class->delivery === Delivery::OnSite && $class->roomId === null),
            'size' => $count(fn (ClassData $class): bool => $class->roomId !== null && $class->size === null),
            'groups' => $count(fn (ClassData $class): bool => $class->groups === []),
            'lecturers' => $count(fn (ClassData $class): bool => $class->lecturers === []),
        ];
    }

    /**
     * Two reports with the same fingerprint do exactly the same. Someone who
     * agreed to one of them has also agreed to the other.
     */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode([
            array_map(fn (ScheduleFileRow $row): array => [$row->number, $row->errors, $row->class?->values()], $this->rows),
            $this->names->added(),
        ], JSON_THROW_ON_ERROR));
    }
}
