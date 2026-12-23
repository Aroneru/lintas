<?php

namespace App\Academic\Import;

use App\Support\Text;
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
 * Reads the room template, filled in as .xlsx or .csv. It only takes the
 * template's own columns, so remarks beside the table stay out of the system.
 */
final class RoomFileReader
{
    private const MAX_ROWS = 5000;

    /** Excel files are packed. A list of rooms never gets this big unpacked. */
    private const MAX_UNPACKED_BYTES = 100 * 1024 * 1024;

    /**
     * @param  string  $name  What the person called the file
     *
     * @throws ValidationException When the file as a whole can't be used
     */
    public function read(string $path, string $name): RoomFile
    {
        $positions = $unused = $rows = [];

        foreach ($this->lines($path, $name) as $number => $cells) {
            if (self::isEmpty($cells)) {
                continue;
            }

            if ($positions === []) {
                [$positions, $unused] = $this->columns($cells);

                continue;
            }

            $row = array_map(
                fn (int $position): ?string => array_key_exists($position, $cells) ? $cells[$position] : '',
                $positions,
            );

            if (self::isEmpty($row)) {
                continue;
            }

            if (count($rows) === self::MAX_ROWS) {
                throw self::problem('too_many_rows', ['max' => self::MAX_ROWS]);
            }

            $rows[$number] = $row;
        }

        return $rows === [] ? throw self::problem('empty') : new RoomFile($name, $rows, $unused);
    }

    /**
     * @return iterable<int, list<string|null>> Cells by row number, as Excel shows it
     */
    private function lines(string $path, string $name): iterable
    {
        $start = (string) file_get_contents($path, length: 4);

        return match (true) {
            $start === "PK\x03\x04" => $this->excel($path),
            $start === "\xD0\xCF\x11\xE0" => throw self::problem('old_excel'),
            Str::endsWith(Str::lower($name), '.xlsx') => throw self::problem('unreadable'),
            default => $this->csv($path),
        };
    }

    /**
     * @return Generator<int, list<string|null>>
     */
    private function excel(string $path): Generator
    {
        $this->checkUnpackedSize($path);
        $reader = new Reader(new Options(SHOULD_PRESERVE_EMPTY_ROWS: true));

        try {
            $reader->open($path);

            foreach ($this->roomSheet($reader)->getRowIterator() as $number => $row) {
                yield $number => array_values(array_map(self::text(...), $row->cells));
            }
        } catch (OpenSpoutException) {
            throw self::problem('unreadable');
        } finally {
            $reader->close();
        }
    }

    private function roomSheet(Reader $reader): Sheet
    {
        $sheets = iterator_to_array($reader->getSheetIterator(), false);

        foreach ($sheets as $sheet) {
            if (Str::lower(trim($sheet->getName())) === 'ruang') {
                return $sheet;
            }
        }

        // Someone may have made the same table in a file of their own.
        return count($sheets) === 1 ? $sheets[0] : throw self::problem('no_sheet');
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

    /** Null when Excel made a date of it, or when its formula is broken. */
    private static function text(Cell $cell): ?string
    {
        $value = $cell instanceof Cell\FormulaCell ? $cell->getComputedValue() : $cell->getValue();

        return match (true) {
            $cell instanceof Cell\ErrorCell => null,
            $value === null => '',
            is_bool($value) => $value ? 'TRUE' : 'FALSE',
            is_scalar($value) => trim((string) $value),
            default => null,
        };
    }

    /**
     * @param  list<string|null>  $cells  The first row
     * @return array{array<string, int>, list<string>} Where each column of the template is, and the other headings
     */
    private function columns(array $cells): array
    {
        $headings = array_map(fn (?string $cell): string => Text::clean($cell), $cells);
        $names = array_map(fn (string $heading): string => str_replace(' ', '_', Str::lower($heading)), $headings);

        $missing = array_diff(RoomFile::COLUMNS, $names);
        if ($missing !== []) {
            throw self::problem('columns_missing', ['columns' => implode(', ', $missing)]);
        }

        $known = array_intersect($names, RoomFile::COLUMNS);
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
     * @param  array<array-key, string|null>  $cells
     */
    private static function isEmpty(array $cells): bool
    {
        return array_filter($cells, fn (?string $cell): bool => $cell !== '') === [];
    }

    /**
     * @param  array<string, string|int>  $details
     */
    private static function problem(string $text, array $details = []): ValidationException
    {
        return ValidationException::withMessages(['file' => __("import.{$text}", $details)]);
    }
}
