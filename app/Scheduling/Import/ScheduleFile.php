<?php

namespace App\Scheduling\Import;

use App\Support\Table\Template;

/**
 * The file with classes, data/templates/template-jadwal.
 */
final class ScheduleFile
{
    public static function template(): Template
    {
        return new Template('Jadwal', [
            'kode_mk', 'nama_mk', 'jenis', 'sks', 'semester', 'kelompok', 'peserta', 'dosen',
            'hari', 'jam_mulai', 'jam_selesai', 'ruang', 'jenis_ruang', 'fasilitas', 'minggu',
        ], times: ['jam_mulai', 'jam_selesai']);
    }
}
