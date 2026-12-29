<?php

namespace App\Support\Table;

/**
 * An uploaded file, just as someone filled it in.
 */
final readonly class Table
{
    /**
     * @param  array<int, array<string, string|null>>  $rows  By row number and column. Null is a cell that isn't text or a number
     * @param  list<string>  $unused  Headings that aren't in the template
     * @param  array<string, int|string>  $about  What the person said about the file, such as its semester
     */
    public function __construct(
        public string $name,
        public array $rows,
        public array $unused = [],
        public array $about = [],
    ) {}
}
