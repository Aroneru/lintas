<?php

namespace App\Scheduling\Import;

use App\Scheduling\ClassData;

/**
 * What one line of a file means.
 */
final readonly class ScheduleFileRow
{
    /**
     * @param  string  $code  Of the course, as it is in the file
     * @param  array<string, string>  $errors  By column. With errors there is no class
     */
    public function __construct(
        public int $number,
        public string $code,
        public array $errors = [],
        public ?ClassData $class = null,
    ) {}
}
