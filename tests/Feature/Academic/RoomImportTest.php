<?php

use App\Academic\Actions\SaveRoom;
use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Import\PendingRoomFile;
use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Academic\RoomData;
use App\Enums\Role;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;

const HEADINGS = ['kode_ruang', 'kampus', 'gedung', 'lantai', 'kapasitas', 'jenis_ruang', 'fasilitas', 'akses_kursi_roda', 'kode_lain', 'pengelola', 'status', 'catatan'];

beforeEach(function () {
    Storage::fake('local');

    $this->campus = Campus::factory()->create(['code' => 'satu', 'name' => 'Kampus IPB Satu', 'sort_order' => 1]);
    $this->building = Building::factory()->for($this->campus)->create(['name' => 'Gedung Hijau', 'code' => 'GH']);
    $this->manager = User::factory()->withRole(Role::RoomManager)->create();
});

/**
 * One line of a file. Whatever isn't given is right.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function line(array $values = []): array
{
    return [...array_fill_keys(HEADINGS, ''), ...[
        'kode_ruang' => 'GH 1.01',
        'kampus' => 'Satu',
        'gedung' => 'Gedung Hijau',
        'lantai' => '1',
        'kapasitas' => '40',
        'jenis_ruang' => 'kelas',
    ], ...$values];
}

/** @param  list<array<string, mixed>>  $lines */
function csvFile(array $lines, string $separator = ',', string $name = 'ruang.csv'): UploadedFile
{
    $stream = fopen('php://temp', 'w+');
    fputcsv($stream, array_keys($lines[0] ?? array_flip(HEADINGS)), $separator, escape: '');
    foreach ($lines as $line) {
        fputcsv($stream, $line, $separator, escape: '');
    }
    rewind($stream);

    return UploadedFile::fake()->createWithContent($name, (string) stream_get_contents($stream));
}

/** @param  array<string, list<Row>>  $sheets */
function excelFile(array $sheets): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'ruang');
    $writer = new Writer;
    $writer->openToFile($path);
    foreach (array_keys($sheets) as $number => $name) {
        $sheet = $number === 0 ? $writer->getCurrentSheet() : $writer->addNewSheetAndMakeItCurrent();
        $sheet->setName($name);
        $writer->addRows($sheets[$name]);
    }
    $writer->close();

    return new UploadedFile($path, 'ruang.xlsx', test: true);
}

function upload(UploadedFile $file, ?User $person = null): TestResponse
{
    return test()->actingAs($person ?? test()->manager)->from('/rooms/import')->post('/rooms/import', ['file' => $file]);
}

/** @return array<string, mixed>|null What the page shows about the file */
function result(): ?array
{
    return test()->get('/rooms/import')->assertOk()->inertiaProps('file');
}

function confirm(?string $seen = null): TestResponse
{
    return test()->from('/rooms/import')->put('/rooms/import', ['fingerprint' => $seen ?? result()['fingerprint'] ?? '']);
}

it('is only for room managers', function () {
    $student = User::factory()->withRole(Role::Student)->create();

    $this->get('/rooms/import')->assertRedirect('/login');
    $this->actingAs($student)->get('/rooms/import')->assertForbidden();
    $this->post('/rooms/import')->assertForbidden();
    $this->put('/rooms/import')->assertForbidden();
    $this->delete('/rooms/import')->assertForbidden();
});

it('offers the template, and says so when someone uploads it empty', function (string $format) {
    $template = $this->actingAs($this->manager)->get("/rooms/import/template.{$format}")->assertOk()
        ->assertDownload("template-data-ruang.{$format}");

    upload(new UploadedFile($template->getFile()->getPathname(), "template-data-ruang.{$format}", test: true))
        ->assertRedirect('/rooms/import')
        ->assertSessionHasErrors(['file' => 'Belum ada ruang di file ini. Di file Excel, isi lembar "Ruang".']);

    expect(result())->toBeNull();
})->with(['xlsx', 'csv']);

it('shows what would change, and saves it after confirming', function () {
    Facility::create(['name' => 'AC']);
    $room = app(SaveRoom::class)->handle(new RoomData('GH 1.01', $this->building->id, 1, 40, RoomType::Classroom, facilities: ['AC'], managedBy: 'Bagian Sarana'));
    Activity::query()->delete();

    upload(csvFile([
        line(['kapasitas' => '60', 'fasilitas' => 'ac, papan tulis', 'pengelola' => 'Bagian Sarana']),
        line(['kode_ruang' => 'GH 2.01', 'lantai' => '-1', 'jenis_ruang' => 'Lab Komputer', 'akses_kursi_roda' => 'YA', 'kode_lain' => 'LAB-1; LAB-2', 'status' => 'renovasi', 'catatan' => 'Kunci di loket']),
    ]))->assertRedirect('/rooms/import')->assertSessionHasNoErrors();

    expect(result())->toMatchArray([
        'name' => 'ruang.csv',
        'wrong' => 0,
        'created' => 1,
        'updated' => 1,
        'same' => 0,
        'errors' => [],
        'unused' => [],
        'new_facilities' => ['papan tulis'],
        'rooms' => [
            ['line' => 3, 'code' => 'GH 2.01', 'building' => 'Gedung Hijau', 'campus' => 'Kampus IPB Satu', 'floor' => -1, 'capacity' => 40, 'type' => 'computer_lab'],
        ],
        'changes' => [
            ['line' => 2, 'code' => 'GH 1.01', 'synthetic' => false, 'changes' => [
                ['field' => 'capacity', 'old' => 40, 'new' => 60],
                ['field' => 'facilities', 'old' => ['AC'], 'new' => ['AC', 'papan tulis']],
            ]],
        ],
    ])
        ->and(Room::count())->toBe(1);

    confirm()->assertRedirect('/rooms')->assertSessionHasNoErrors();

    $new = Room::firstWhere('code', 'GH 2.01');
    expect($room->fresh()->capacity)->toBe(60)
        ->and($room->facilities()->pluck('name')->all())->toBe(['AC', 'papan tulis'])
        ->and($new->only(['floor', 'capacity', 'note', 'synthetic']))->toBe(['floor' => -1, 'capacity' => 40, 'note' => 'Kunci di loket', 'synthetic' => false])
        ->and($new->step_free)->toBe(StepFree::Yes)
        ->and($new->status)->toBe(RoomStatus::Renovation)
        ->and($new->aliases()->pluck('code')->all())->toBe(['LAB-1', 'LAB-2'])
        ->and(Activity::pluck('properties')->pluck('source')->all())->toBe(['import', 'import'])
        ->and(result())->toBeNull();
});

it('reads the sheet "Ruang" of an Excel file, with the row numbers that Excel shows', function () {
    $values = array_values(line(['lantai' => 2, 'kapasitas' => 60.0, 'fasilitas' => "AC\nproyektor"]));

    upload(excelFile([
        'Petunjuk' => [Row::fromValues(['Isi lembar Ruang'])],
        'Ruang' => [
            Row::fromValues(HEADINGS),
            Row::fromValues([]),
            Row::fromValues($values),
            Row::fromValues(array_fill(0, 12, '')),
        ],
        'Contoh' => [Row::fromValues(HEADINGS), Row::fromValues(array_values(line(['kode_ruang' => 'Contoh 1'])))],
    ]))->assertSessionHasNoErrors();

    expect(result()['rooms'])->toHaveCount(1)
        ->and(result()['rooms'][0])->toMatchArray(['line' => 3, 'code' => 'GH 1.01', 'floor' => 2, 'capacity' => 60])
        ->and(result()['new_facilities'])->toBe(['AC', 'proyektor']);
});

it('reads a file that Excel saved as CSV on an Indonesian computer', function () {
    $file = csvFile([line(['catatan' => 'Dekat kafé; lewat tangga'])], ';');
    $content = str_replace("\n", "\r\n", (string) $file->getContent());

    upload(UploadedFile::fake()->createWithContent('ruang.csv', mb_convert_encoding($content, 'Windows-1252', 'UTF-8')));
    confirm();

    expect(Room::sole()->note)->toBe('Dekat kafé; lewat tangga');
});

it('reads CSV files with a byte order mark or in UTF-16', function (string $mark, string $encoding) {
    $content = (string) csvFile([line(['catatan' => 'Dekat kafé'])], "\t")->getContent();

    upload(UploadedFile::fake()->createWithContent('ruang.csv', $mark.mb_convert_encoding($content, $encoding, 'UTF-8')));
    confirm();

    expect(Room::sole()->note)->toBe('Dekat kafé');
})->with([
    'UTF-8' => ["\xEF\xBB\xBF", 'UTF-8'],
    'UTF-16' => ["\xFF\xFE", 'UTF-16LE'],
]);

it('shows every mistake with its row and column, and saves nothing', function () {
    upload(csvFile([
        line(),
        line(['kode_ruang' => '']),
        line(['kode_ruang' => 'A3', 'kampus' => 'Lainnya']),
        line(['kode_ruang' => 'A4', 'gedung' => 'Gedung Ungu']),
        line(['kode_ruang' => 'A5', 'lantai' => 'dasar']),
        line(['kode_ruang' => 'A6', 'kapasitas' => '0']),
        line(['kode_ruang' => 'A7', 'jenis_ruang' => 'aula', 'status' => 'rusak']),
        line(['kode_ruang' => 'A8', 'akses_kursi_roda' => 'mungkin']),
        line(['kode_ruang' => 'gh 1.01']),
        line(['kode_ruang' => 'SIN-1']),
        line(['kode_ruang' => 'A11', 'pengelola' => str_repeat('a', 121)]),
        line(['kode_ruang' => 'A12', 'fasilitas' => str_repeat('a', 61)]),
    ]));

    expect(result())->toMatchArray([
        'wrong' => 11,
        'errors' => [
            ['line' => 3, 'code' => '', 'column' => 'kode_ruang', 'message' => 'Belum diisi.'],
            ['line' => 4, 'code' => 'A3', 'column' => 'kampus', 'message' => 'Pilih salah satu: Satu. Kampus lain belum ada di peta.'],
            ['line' => 5, 'code' => 'A4', 'column' => 'gedung', 'message' => 'Tidak ada gedung "Gedung Ungu" di Satu. Beri nama atau kode itu pada gedungnya di peta, lalu periksa lagi.'],
            ['line' => 6, 'code' => 'A5', 'column' => 'lantai', 'message' => 'Isi dengan angka bulat.'],
            ['line' => 7, 'code' => 'A6', 'column' => 'kapasitas', 'message' => 'Harus antara 1 dan 5000.'],
            ['line' => 8, 'code' => 'A7', 'column' => 'jenis_ruang', 'message' => 'Pilih salah satu: kelas, auditorium, lab komputer, laboratorium, studio, rapat, lapangan, lainnya.'],
            ['line' => 8, 'code' => 'A7', 'column' => 'status', 'message' => 'Pilih salah satu: aktif, renovasi, tidak dipakai.'],
            ['line' => 9, 'code' => 'A8', 'column' => 'akses_kursi_roda', 'message' => 'Pilih salah satu: ya, tidak, tidak tahu.'],
            ['line' => 10, 'code' => 'gh 1.01', 'column' => 'kode_ruang', 'message' => 'Kode gh 1.01 juga ada di baris 2.'],
            ['line' => 11, 'code' => 'SIN-1', 'column' => 'kode_ruang', 'message' => 'Kode yang diawali SIN- hanya untuk ruang contoh. Pakai kode lain.'],
            ['line' => 12, 'code' => 'A11', 'column' => 'pengelola', 'message' => 'Paling panjang 120 huruf.'],
            ['line' => 13, 'code' => 'A12', 'column' => 'fasilitas', 'message' => 'Paling panjang 60 huruf.'],
        ],
    ]);

    confirm()->assertRedirect('/rooms/import')->assertSessionHasErrors('fingerprint');
    expect(Room::count())->toBe(0);
});

it('changes nothing when the same file is imported again', function () {
    $file = fn () => csvFile([line(['fasilitas' => 'Proyektor, AC', 'kode_lain' => 'B1, A1']), line(['kode_ruang' => 'GH 1.02'])]);
    upload($file());
    confirm();
    $entries = Activity::count();
    $before = Room::orderBy('id')->get(['id', 'updated_at'])->toArray();

    $this->travel(5)->minutes();
    upload($file());

    expect(result())->toMatchArray(['wrong' => 0, 'created' => 0, 'updated' => 0, 'same' => 2, 'rooms' => [], 'changes' => [], 'new_facilities' => []]);

    confirm()->assertSessionHasNoErrors();
    expect(Activity::count())->toBe($entries)
        ->and(Room::orderBy('id')->get(['id', 'updated_at'])->toArray())->toBe($before);
});

it('finds a building by name, code or another name', function (string $text) {
    $zone = Zone::factory()->for($this->campus)->create(['code' => 'FPIK']);
    $this->building->update(['name' => 'Gedung Hijau', 'code' => 'GH', 'other_names' => 'Rumah Kaca; Green House', 'zone_id' => $zone->id]);

    upload(csvFile([line(['gedung' => $text])]));

    expect(result()['rooms'][0]['building'] ?? null)->toBe('Gedung Hijau, zona FPIK');
})->with(['Gedung Hijau', 'gedung  HIJAU', 'gh', 'Rumah Kaca', 'green house', 'Gedung Hijau, zona FPIK', 'Gedung Hijau, zone FPIK']);

it('asks for the zone when several buildings have the same name', function () {
    foreach (['FPIK', 'FAPET'] as $code) {
        $zone = Zone::factory()->for($this->campus)->create(['code' => $code]);
        Building::factory()->for($this->campus)->create(['name' => 'Wing 7', 'zone_id' => $zone->id]);
    }

    upload(csvFile([
        line(['gedung' => 'Wing 7']),
        line(['kode_ruang' => 'W7', 'gedung' => 'wing 7, zona fapet']),
        line(['kode_ruang' => 'W8', 'gedung' => 'Hijau']),
    ]));

    expect(result()['errors'])->toBe([
        ['line' => 2, 'code' => 'GH 1.01', 'column' => 'gedung', 'message' => 'Ada 2 gedung "Wing 7" di Satu: "Wing 7, zona FPIK", "Wing 7, zona FAPET". Tulis lengkap dengan zonanya, atau pakai kode gedung.'],
        ['line' => 4, 'code' => 'W8', 'column' => 'gedung', 'message' => 'Tidak ada gedung "Hijau" di Satu. Mungkin maksud Anda "Gedung Hijau".'],
    ]);
});

it('only takes a building of the right campus', function () {
    Campus::factory()->create(['code' => 'dua-lima', 'name' => 'Kampus IPB Dua Lima (Vokasi)', 'sort_order' => 2]);

    upload(csvFile([
        line(['kampus' => 'dua lima']),
        line(['kode_ruang' => 'A2', 'kampus' => 'kampus ipb satu']),
    ]));

    expect(array_column(result()['errors'], 'message', 'line'))->toBe([
        2 => 'Tidak ada gedung "Gedung Hijau" di Dua Lima. Beri nama atau kode itu pada gedungnya di peta, lalu periksa lagi.',
    ]);
});

it('refuses codes that belong to another room', function () {
    $room = Room::factory()->for($this->building)->create(['code' => 'GH 9']);
    $room->aliases()->create(['code' => 'LAMA-9']);

    upload(csvFile([
        line(['kode_ruang' => 'lama-9']),
        line(['kode_ruang' => 'A2', 'kode_lain' => 'gh 9, X1']),
        line(['kode_ruang' => 'A3', 'kode_lain' => 'x1']),
        line(['kode_ruang' => 'GH 9', 'kode_lain' => 'LAMA-9']),
    ]));

    expect(array_column(result()['errors'], 'message', 'line'))->toBe([
        2 => 'lama-9 sudah dipakai oleh ruang GH 9.',
        3 => 'gh 9 sudah dipakai oleh ruang GH 9.',
        4 => 'Kode x1 juga ada di baris 3.',
    ]);
});

it('points out cells that Excel changed into a date', function () {
    $cells = Row::fromValues(array_values(line()))->cells;
    $cells[0] = Cell::fromValue(new DateTimeImmutable('2026-10-03'), (new Style)->withFormat('dd/mm/yyyy'));

    upload(excelFile(['Ruang' => [Row::fromValues(HEADINGS), new Row($cells)]]));

    expect(result()['errors'])->toBe([[
        'line' => 2,
        'code' => '',
        'column' => 'kode_ruang',
        'message' => 'Excel membaca isi sel ini sebagai tanggal atau rumus yang salah. Ubah format selnya menjadi Teks, lalu ketik lagi.',
    ]]);
});

it('keeps only the columns of the template', function () {
    upload(csvFile([
        ['No' => '1', ...line(), 'Nama dosen' => 'Budi Contoh'],
        ['No' => '2', ...array_fill_keys(HEADINGS, ''), 'Nama dosen' => ''],
    ]))->assertSessionHasNoErrors();

    expect(result())->toMatchArray(['created' => 1, 'unused' => ['No', 'Nama dosen']])
        ->and(Storage::disk('local')->allFiles())->toHaveCount(1)
        ->and(Storage::disk('local')->get(Storage::disk('local')->allFiles()[0]))->not->toContain('Budi');
});

it('explains why a file can\'t be used at all', function (Closure $file, string $message) {
    upload($file())->assertRedirect('/rooms/import')->assertSessionHasErrors(['file' => $message]);

    expect(result())->toBeNull();
})->with([
    'another type' => [
        fn () => UploadedFile::fake()->create('ruang.pdf', 10),
        'Pilih file .xlsx atau .csv. File .xls perlu disimpan dulu sebagai .xlsx di Excel.',
    ],
    'too big' => [
        fn () => UploadedFile::fake()->create('ruang.csv', 5121),
        'File ini terlalu besar. Paling besar 5 MB.',
    ],
    'refused by PHP' => [
        fn () => new UploadedFile(__FILE__, 'ruang.csv', error: UPLOAD_ERR_INI_SIZE, test: true),
        'File tidak berhasil diunggah. Mungkin terlalu besar, paling besar 5 MB.',
    ],
    'with a password' => [
        fn () => UploadedFile::fake()->createWithContent('ruang.xlsx', "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\0", 600)),
        'File ini dikunci dengan sandi atau memakai format Excel lama. Simpan sebagai .xlsx tanpa sandi, lalu unggah lagi.',
    ],
    'not Excel inside' => [
        fn () => UploadedFile::fake()->createWithContent('ruang.xlsx', 'kode_ruang,kampus'),
        'File ini tidak bisa dibaca. Buka di Excel, simpan ulang sebagai .xlsx, lalu unggah lagi.',
    ],
    'a damaged Excel file' => [
        fn () => UploadedFile::fake()->createWithContent('ruang.xlsx', "PK\x03\x04".str_repeat('x', 600)),
        'File ini tidak bisa dibaca. Buka di Excel, simpan ulang sebagai .xlsx, lalu unggah lagi.',
    ],
    'without the sheet' => [
        fn () => excelFile(['Satu' => [Row::fromValues(HEADINGS)], 'Dua' => []]),
        'Lembar "Ruang" tidak ada di file ini. Pakai template tanpa mengubah nama lembarnya.',
    ],
    'without some columns' => [
        fn () => csvFile([array_diff_key(line(), ['kapasitas' => 1, 'status' => 1])]),
        'Baris pertama harus berisi judul kolom dari template. Yang belum ada: kapasitas, status.',
    ],
    'with a column twice' => [
        fn () => csvFile([[...line(), 'Kapasitas' => '40']]),
        'Kolom ini ada lebih dari sekali: kapasitas. Hapus yang tidak dipakai.',
    ],
    'with nothing in it' => [
        fn () => UploadedFile::fake()->createWithContent('ruang.csv', "\n\n"),
        'Belum ada ruang di file ini. Di file Excel, isi lembar "Ruang".',
    ],
    'too many rows' => [
        fn () => csvFile(array_fill(0, 5001, line())),
        'File ini berisi lebih dari 5000 ruang. Bagi menjadi beberapa file.',
    ],
]);

it('checks again before saving, because buildings may be gone by then', function () {
    upload(csvFile([line(), line(['kode_ruang' => 'GH 1.02'])]));
    $seen = result()['fingerprint'];
    $this->building->delete();

    confirm($seen)->assertRedirect('/rooms/import')->assertSessionHasErrors([
        'fingerprint' => 'Data ruang atau gedung berubah setelah file ini diperiksa, jadi belum ada yang disimpan. Lihat hasil yang baru, lalu simpan lagi.',
    ]);

    expect(Room::count())->toBe(0)
        ->and(result()['wrong'])->toBe(2);
});

it('never overwrites a change that the person hasn\'t seen', function () {
    $room = Room::factory()->for($this->building)->create(['code' => 'GH 1.01', 'capacity' => 30]);
    upload(csvFile([line(['kapasitas' => '60'])]));
    $seen = result()['fingerprint'];
    $room->update(['capacity' => 45]);

    confirm($seen)->assertSessionHasErrors('fingerprint');
    expect($room->fresh()->capacity)->toBe(45)
        ->and(result()['changes'][0]['changes'])->toBe([['field' => 'capacity', 'old' => 45, 'new' => 60]]);

    confirm()->assertSessionHasNoErrors();
    expect($room->fresh()->capacity)->toBe(60);
});

it('saves once when someone confirms twice', function () {
    upload(csvFile([line()]));
    $seen = result()['fingerprint'];

    confirm($seen)->assertRedirect('/rooms');
    confirm($seen)->assertRedirect('/rooms/import')->assertSessionHasNoErrors();

    expect(Room::count())->toBe(1);
});

it('keeps a file private, and not for longer than a day', function () {
    upload(csvFile([line()]));
    $this->actingAs(User::factory()->withRole(Role::RoomManager)->create());
    expect(result())->toBeNull();

    $this->actingAs($this->manager);
    expect(result())->not->toBeNull();
    $this->delete('/rooms/import')->assertRedirect('/rooms/import');
    expect(result())->toBeNull()
        ->and(Storage::disk('local')->allFiles())->toBe([]);

    upload(csvFile([line()]));
    $this->travel(25)->hours();
    expect(result())->toBeNull();

    $this->travelBack();
    upload(csvFile([line()]));
    PendingRoomFile::forgetOld();
    expect(Storage::disk('local')->allFiles())->toHaveCount(1);
    $this->travel(25)->hours();
    PendingRoomFile::forgetOld();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('needs the same number of queries for a long file', function () {
    $count = function (int $rows): int {
        upload(csvFile(array_map(fn (int $number): array => line(['kode_ruang' => "R{$number}", 'fasilitas' => "AC, alat {$number}"]), range(1, $rows))));
        result();
        DB::flushQueryLog();
        DB::enableQueryLog();
        result();

        return count(DB::getQueryLog());
    };

    expect($count(30))->toBe($count(2));
});
