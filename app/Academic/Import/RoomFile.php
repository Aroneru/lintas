<?php

namespace App\Academic\Import;

/**
 * The rooms in an uploaded file, just as someone typed them.
 */
final readonly class RoomFile
{
    /** The columns of data/templates/template-data-ruang. */
    public const COLUMNS = [
        'kode_ruang', 'kampus', 'gedung', 'lantai', 'kapasitas', 'jenis_ruang',
        'fasilitas', 'akses_kursi_roda', 'kode_lain', 'pengelola', 'status', 'catatan',
    ];

    /**
     * @param  array<int, array<string, string|null>>  $rows  By row number and column. Null is a cell that isn't text or a number
     * @param  list<string>  $unused  Headings that aren't in the template
     */
    public function __construct(
        public string $name,
        public array $rows,
        public array $unused = [],
    ) {}
}
