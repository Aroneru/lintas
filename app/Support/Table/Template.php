<?php

namespace App\Support\Table;

/**
 * A table that people fill in with Excel. The files are in data/templates.
 */
final readonly class Template
{
    /**
     * @param  string  $sheet  The sheet of the Excel file that they fill in
     * @param  list<string>  $columns
     * @param  list<string>  $times  The columns with a time of the day. Excel has its own way to keep those
     */
    public function __construct(
        public string $sheet,
        public array $columns,
        public array $times = [],
    ) {}
}
