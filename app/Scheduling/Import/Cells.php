<?php

namespace App\Scheduling\Import;

use App\Support\Clock;
use App\Support\Text;
use Illuminate\Support\Str;

/**
 * The cells of one line. Every method gives the value of a cell, or null if it
 * is empty or wrong, and keeps what is wrong with it.
 */
final class Cells
{
    /** @var array<string, string> By column. One message per cell is enough */
    private array $mistakes;

    /** @var array<string, string> */
    private array $texts;

    /**
     * @param  array<string, string|null>  $cells  By column. Null is a cell that isn't text or a number
     */
    public function __construct(private readonly array $cells)
    {
        $this->mistakes = array_fill_keys(array_keys($cells, null, true), __('import.cell_not_text'));
        $this->texts = array_map(Text::clean(...), $cells);
    }

    /** Only the first message of a cell counts. */
    public function refuse(string $column, string $message): void
    {
        $this->mistakes[$column] ??= $message;
    }

    /** @return array<string, string> What is wrong, by column and in the order of the columns */
    public function mistakes(): array
    {
        return array_replace(array_intersect_key($this->texts, $this->mistakes), $this->mistakes);
    }

    /** The same for two lines that say the same. */
    public function content(): string
    {
        return Str::lower(implode("\n", $this->texts));
    }

    /** With its line breaks. */
    public function raw(string $column): string
    {
        return mb_scrub((string) $this->cells[$column]);
    }

    public function isEmpty(string $column): bool
    {
        return $this->cells[$column] === '';
    }

    public function text(string $column, int $longest = PHP_INT_MAX): string
    {
        if (mb_strlen($this->texts[$column]) > $longest) {
            $this->refuse($column, __('import.cell_length', ['max' => $longest]));
        }

        return $this->texts[$column];
    }

    public function number(string $column, int $min, int $max): ?int
    {
        $text = $this->texts[$column];

        if ($text === '') {
            return null;
        }

        if (preg_match('/^-?\d{1,9}$/', $text) !== 1) {
            $this->refuse($column, __('import.cell_integer'));

            return null;
        }

        if ((int) $text < $min || (int) $text > $max) {
            $this->refuse($column, __('import.cell_between', ['min' => $min, 'max' => $max]));

            return null;
        }

        return (int) $text;
    }

    /** In minutes since midnight. */
    public function time(string $column): ?int
    {
        $text = $this->texts[$column];
        $time = Clock::read($text);

        if ($time === null && $text !== '') {
            $this->refuse($column, __('schedules.cell_time'));
        }

        return $time;
    }
}
