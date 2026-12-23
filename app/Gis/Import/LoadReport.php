<?php

namespace App\Gis\Import;

/**
 * What loading the places did, per table.
 */
final readonly class LoadReport
{
    /**
     * @param  array<string, array{created: int, updated: int, unchanged: int}>  $tables
     */
    public function __construct(public array $tables) {}

    public function created(): int
    {
        return array_sum(array_column($this->tables, 'created'));
    }

    public function updated(): int
    {
        return array_sum(array_column($this->tables, 'updated'));
    }
}
