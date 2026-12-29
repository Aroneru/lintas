<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Files such as people upload, made during a test.
 */
final class TestFile
{
    /**
     * @param  list<string>  $headings
     * @param  list<array<string, mixed>>  $lines
     */
    public static function csv(array $headings, array $lines, string $separator = ',', string $name = 'contoh.csv'): UploadedFile
    {
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, $headings, $separator, escape: '');
        foreach ($lines as $line) {
            fputcsv($stream, $line, $separator, escape: '');
        }
        rewind($stream);

        return UploadedFile::fake()->createWithContent($name, (string) stream_get_contents($stream));
    }

    /** @param  array<string, list<Row>>  $sheets */
    public static function excel(array $sheets, string $name = 'contoh.xlsx'): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'contoh');
        $writer = new Writer;
        $writer->openToFile($path);
        foreach (array_keys($sheets) as $number => $sheetName) {
            $sheet = $number === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
            $sheet->setName($sheetName);
            $writer->addRows($sheets[$sheetName]);
        }
        $writer->close();

        return new UploadedFile($path, $name, test: true);
    }
}
