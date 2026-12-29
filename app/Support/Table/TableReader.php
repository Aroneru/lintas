<?php

namespace App\Support\Table;

use App\Support\Text;
use DateTimeInterface;
use Generator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Reader\XLSX\Sheet;
use ZipArchive;

/**
 * Reads a template that someone filled in, as .xlsx or .csv. It only takes the
 * template's own columns, so remarks beside the table stay out of the system.
 *
 * A cell is null if its formula is broken.
 *
 * @phpstan-type Cells list<string|DateTimeInterface|null>
 */
final class TableReader
{
    private const MAX_ROWS = 5000;

    /** Excel files are packed. A list of rooms or classes never gets this big unpacked. */
    private const MAX_UNPACKED_BYTES = 100 * 1024 * 1024;

    /**
     * @param  string  $name  What the person called the file
     *
     * @throws ValidationException When the file as a whole can't be used
     */
    public function read(Template $template, string $path, string $name): Table
    {
        $positions = $unused = $rows = [];

        foreach ($this->lines($template, $path, $name) as $number => $cells) {
            if (self::isEmpty($cells)) {
                continue;
            }

            if ($positions === []) {
                [$positions, $unused] = $this->columns($template, $cells);

                continue;
            }

            $row = [];
            foreach ($positions as $column => $position) {
                $cell = array_key_exists($position, $cells) ? $cells[$position] : '';
                $row[$column] = $cell instanceof DateTimeInterface
                    ? self::time($cell, in_array($column, $template->times, true))
                    : $cell;
            }

            if (self::isEmpty($row)) {
                continue;
            }

            if (count($rows) === self::MAX_ROWS) {
                throw self::problem('too_many_rows', ['max' => self::MAX_ROWS]);
            }

            $rows[$number] = $row;
        }

        return $rows === [] ? throw self::problem('empty', ['sheet' => $template->sheet]) : new Table($name, $rows, $unused);
    }

    /**
     * @return iterable<int, Cells> By row number, as Excel shows it
     */
    private function lines(Template $template, string $path, string $name): iterable
    {
        $start = (string) file_get_contents($path, length: 4);

        return match (true) {
            $start === "PK\x03\x04" => $this->excel($template, $path),
            $start === "\xD0\xCF\x11\xE0" => throw self::problem('old_excel'),
            Str::endsWith(Str::lower($name), '.xlsx') => throw self::problem('unreadable'),
            default => $this->csv($path),
        };
    }

    /**
     * @return Generator<int, Cells>
     */
    private function excel(Template $template, string $path): Generator
    {
        $this->checkUnpackedSize($path);
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);

            foreach ($this->sheet($template, $reader)->getRowIterator() as $number => $row) {
                yield $number => array_values(array_map(self::value(...), $row->cells));
            }
        } catch (OpenSpoutException) {
            throw self::problem('unreadable');
        } finally {
            $reader->close();
        }
    }

    private function sheet(Template $template, Reader $reader): Sheet
    {
        $sheets = iterator_to_array($reader->getSheetIterator(), false);

        foreach ($sheets as $sheet) {
            if (Str::lower(trim($sheet->getName())) === Str::lower($template->sheet)) {
                return $sheet;
            }
        }

        // Someone may have made the same table in a file of their own.
        return count($sheets) === 1 ? $sheets[0] : throw self::problem('no_sheet', ['sheet' => $template->sheet]);
    }

    private function checkUnpackedSize(string $path): void
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw self::problem('unreadable');
        }

        $bytes = 0;
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $bytes += $zip->statIndex($index)['size'] ?? 0;
        }
        $zip->close();

        if ($bytes > self::MAX_UNPACKED_BYTES) {
            throw self::problem('too_big');
        }
    }

    /**
     * Excel follows the settings of the computer when it saves a CSV file. In
     * Indonesia that means ";" between the cells and an older encoding.
     *
     * @return Generator<int, list<string>>
     */
    private function csv(string $path): Generator
    {
        $text = str_replace(["\r\n", "\r"], "\n", self::utf8((string) file_get_contents($path)));
        $separator = self::separator(Str::before(ltrim($text), "\n"));

        $stream = fopen('php://temp', 'w+') ?: throw self::problem('unreadable');
        fwrite($stream, $text);
        rewind($stream);

        for ($number = 1; $cells = fgetcsv($stream, separator: $separator, escape: ''); $number++) {
            yield $number => array_map(fn (?string $cell): string => trim((string) $cell), $cells);
        }

        fclose($stream);
    }

    private static function utf8(string $text): string
    {
        return match (true) {
            str_starts_with($text, "\xEF\xBB\xBF") => substr($text, 3),
            str_starts_with($text, "\xFF\xFE") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE'),
            str_starts_with($text, "\xFE\xFF") => mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($text, 'UTF-8') => $text,
            default => mb_convert_encoding($text, 'UTF-8', 'Windows-1252'),
        };
    }

    /** The one that the headings have most of. */
    private static function separator(string $headings): string
    {
        return collect([',', ';', "\t"])
            ->sortByDesc(fn (string $separator): int => substr_count($headings, $separator))
            ->firstOrFail();
    }

    private static function value(Cell $cell): string|DateTimeInterface|null
    {
        $value = $cell instanceof Cell\FormulaCell ? $cell->getComputedValue() : $cell->getValue();

        return match (true) {
            $cell instanceof Cell\ErrorCell => null,
            $value === null => '',
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            is_scalar($value) => trim((string) $value),
            $value instanceof DateTimeInterface => $value,
            default => null,
        };
    }

    /**
     * Excel keeps a time as a part of its day zero, which is in 1899 or in
     * 1904. Anything else is a real date, and no column has those.
     */
    private static function time(DateTimeInterface $cell, bool $isTime): ?string
    {
        return $isTime && (int) $cell->format('Y') < 1905 ? $cell->format('H:i') : null;
    }

    /**
     * @param  Cells  $cells  The first row
     * @return array{array<string, int>, list<string>} Where each column of the template is, and the other headings
     */
    private function columns(Template $template, array $cells): array
    {
        $headings = array_map(Text::clean(...), $cells);
        $names = array_map(fn (string $heading): string => str_replace(' ', '_', Str::lower($heading)), $headings);

        $missing = array_diff($template->columns, $names);
        if ($missing !== []) {
            throw self::problem('columns_missing', ['columns' => implode(', ', $missing)]);
        }

        $known = array_intersect($names, $template->columns);
        $repeated = array_diff_key($known, array_unique($known));
        if ($repeated !== []) {
            throw self::problem('columns_repeated', ['columns' => implode(', ', array_unique($repeated))]);
        }

        return [
            array_flip($known),
            array_values(array_filter(
                array_diff_key($headings, $known),
                fn (string $heading): bool => $heading !== '',
            )),
        ];
    }

    /**
     * @param  array<array-key, string|DateTimeInterface|null>  $cells
     */
    private static function isEmpty(array $cells): bool
    {
        return array_filter($cells, fn (string|DateTimeInterface|null $cell): bool => $cell !== '') === [];
    }

    /**
     * @param  array<string, string|int>  $details
     */
    private static function problem(string $text, array $details = []): ValidationException
    {
        return ValidationException::withMessages(['file' => __("import.{$text}", $details)]);
    }
}
