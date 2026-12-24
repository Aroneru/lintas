<?php

namespace App\Support;

use RuntimeException;

/**
 * Our own CSV files: UTF-8, commas, a header on the first line. Files from
 * users go through App\Academic\Import, which expects more surprises.
 */
final class Csv
{
    /**
     * @return list<array<string, string>> Keyed by the names in the header
     */
    public static function read(string $path): array
    {
        $file = fopen($path, 'r') ?: throw new RuntimeException("Can't open {$path}.");
        $header = fgetcsv($file, escape: '') ?: [];

        $rows = [];
        while ($row = fgetcsv($file, escape: '')) {
            $rows[] = array_combine($header, $row);
        }
        fclose($file);

        return $rows;
    }

    /**
     * @param  iterable<array<string, string|int|float|null>>  $rows  All with the same keys, which become the header
     */
    public static function write(string $path, iterable $rows): void
    {
        $file = fopen($path, 'w') ?: throw new RuntimeException("Can't write {$path}.");

        $header = null;
        foreach ($rows as $row) {
            if ($header === null) {
                fputcsv($file, $header = array_keys($row), escape: '');
            }
            fputcsv($file, $row, escape: '');
        }
        fclose($file);
    }
}
