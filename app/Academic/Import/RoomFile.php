<?php

namespace App\Academic\Import;

use App\Support\Table\Template;

/**
 * The file with rooms, data/templates/template-data-ruang.
 */
final class RoomFile
{
    public static function template(): Template
    {
        return new Template('Ruang', [
            'kode_ruang', 'kampus', 'gedung', 'lantai', 'kapasitas', 'jenis_ruang',
            'fasilitas', 'akses_kursi_roda', 'kode_lain', 'pengelola', 'status', 'catatan',
        ]);
    }
}
