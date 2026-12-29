<?php

use App\Academic\Enums\RoomType;
use App\Academic\Models\Course;
use App\Academic\Models\Facility;
use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Enums\Role;
use App\Models\User;
use App\Scheduling\Enums\AuditStatus;
use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Enums\Delivery;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Validation\Weeks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Scheduling\World;
use Tests\Feature\TestFile;

const CLASS_COLUMNS = [
    'kode_mk', 'nama_mk', 'jenis', 'sks', 'semester', 'kelompok', 'peserta', 'dosen',
    'hari', 'jam_mulai', 'jam_selesai', 'ruang', 'jenis_ruang', 'fasilitas', 'minggu',
];

beforeEach(function () {
    Storage::fake('local');
    $this->world = new World;
    $this->term = $this->world->schedule->term;
    $this->scheduler = User::factory()->withRole(Role::Scheduler)->create();
});

/**
 * One class in a file. Whatever isn't given is right.
 *
 * @param  array<string, mixed>  $values
 * @return array<string, mixed>
 */
function classLine(array $values = []): array
{
    return [...array_fill_keys(CLASS_COLUMNS, ''), ...[
        'kode_mk' => 'MK101',
        'nama_mk' => 'Basis Data',
        'jenis' => 'kuliah',
        'sks' => '2',
        'semester' => '3',
        'kelompok' => 'TPL A',
        'hari' => 'Senin',
        'jam_mulai' => '08:00',
        'ruang' => 'CLB 1.01',
    ], ...$values];
}

/** @param  UploadedFile|list<array<string, mixed>>  $file  Or its lines */
function uploadSchedule(UploadedFile|array $file): TestResponse
{
    return test()->actingAs(test()->scheduler)->from('/schedules/import')->post('/schedules/import', [
        'term_id' => test()->term->id,
        'file' => is_array($file) ? TestFile::csv(CLASS_COLUMNS, $file, name: 'Jadwal Vokasi.csv') : $file,
    ]);
}

/** @return array<string, mixed>|null What the page shows about the file */
function checkedSchedule(): ?array
{
    return test()->get('/schedules/import')->assertOk()->inertiaProps('file');
}

function saveSchedule(string $name = 'Vokasi', ?string $seen = null): TestResponse
{
    return test()->from('/schedules/import')->put('/schedules/import', [
        'name' => $name,
        'fingerprint' => $seen ?? checkedSchedule()['fingerprint'] ?? '',
    ]);
}

/**
 * The classes of a file after saving it.
 *
 * @param  list<array<string, mixed>>  $lines
 * @return list<ClassSession>
 */
function importedClasses(array $lines): array
{
    uploadSchedule($lines)->assertSessionHasNoErrors();
    expect(checkedSchedule()['errors'])->toBe([]);
    saveSchedule()->assertSessionHasNoErrors();

    return Schedule::firstWhere('name', 'Vokasi')->classes()->with(['groups', 'lecturers'])->orderBy('id')->get()->all();
}

/** @return array<string, string> The messages by column, for a file with only this line */
function mistakesIn(array $values): array
{
    uploadSchedule([classLine($values)]);

    return array_column(checkedSchedule()['errors'], 'message', 'column');
}

it('is only for schedulers', function () {
    foreach ([Role::Student, Role::RoomManager, Role::DepartmentAdmin] as $role) {
        $this->actingAs(User::factory()->withRole($role)->create());

        $this->get('/schedules/import')->assertForbidden();
        $this->post('/schedules/import')->assertForbidden();
        $this->put('/schedules/import')->assertForbidden();
        $this->delete('/schedules/import')->assertForbidden();
        $this->get('/schedules/import/template.xlsx')->assertForbidden();
    }
});

it('offers the template, and says so when someone uploads it empty', function (string $format) {
    $template = $this->actingAs($this->scheduler)->get("/schedules/import/template.{$format}")->assertOk()
        ->assertDownload("template-jadwal.{$format}");

    uploadSchedule(new UploadedFile($template->getFile()->getPathname(), "template-jadwal.{$format}", test: true))
        ->assertRedirect('/schedules/import')
        ->assertSessionHasErrors(['file' => 'Belum ada baris yang terisi di file ini. Di file Excel, isi lembar "Jadwal".']);

    expect(checkedSchedule())->toBeNull();
})->with(['xlsx', 'csv']);

it('knows the words of the template, and can import its examples', function () {
    $reader = new Reader;
    $reader->open(base_path('data/templates/template-jadwal.xlsx'));
    $sheets = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        $sheets[$sheet->getName()] = array_values(iterator_to_array($sheet->getRowIterator()));
    }
    $reader->close();

    $rows = array_map(fn (Row $row): array => $row->toArray(), $sheets['Pilihan']);
    $choices = array_map(fn (int $column): array => array_slice(array_filter(array_column($rows, $column)), 1), array_flip($rows[0]));
    expect($choices)->toBe([
        'jenis' => ClassKind::words(),
        'hari' => ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'],
        'jenis_ruang' => RoomType::words(),
    ]);

    $this->world->room($this->world->cilibende, 'A 1.05');
    $this->world->room($this->world->cilibende, 'A 2.01');
    $this->world->campus('Dramaga', 'FAPERTA');

    // Above them it says that they are invented.
    uploadSchedule(TestFile::excel(['Jadwal' => array_slice($sheets['Contoh'], 1)]))->assertSessionHasNoErrors();

    expect(checkedSchedule())->toMatchArray(['wrong' => 0, 'errors' => [], 'count' => 5, 'unused' => [], 'notes' => []]);
});

it('shows what is in a file, and saves it as a new schedule after confirming', function () {
    $known = Course::factory()->create(['code' => 'MK101', 'name' => 'Basis Data']);
    Activity::query()->delete();

    uploadSchedule([
        classLine(['peserta' => '40', 'dosen' => 'Dr. Ani Contoh, S.T., M.T.', 'jam_selesai' => '09:40']),
        classLine(['jenis' => 'Praktikum', 'sks' => '1', 'kelompok' => 'TPL A P1', 'hari' => "Jum'at", 'jam_mulai' => '13.00', 'jenis_ruang' => 'lab komputer; studio', 'fasilitas' => '40 komputer', 'minggu' => '1-7']),
        classLine(['kode_mk' => 'MK102', 'nama_mk' => 'Statistika', 'jenis' => 'responsi', 'sks' => '1', 'kelompok' => 'TPL A; TPL B', 'hari' => '', 'jam_mulai' => '', 'ruang' => '']),
    ])->assertRedirect('/schedules/import')->assertSessionHasNoErrors();

    expect(checkedSchedule())->toMatchArray([
        'name' => 'Jadwal Vokasi.csv',
        'suggestion' => 'Jadwal Vokasi',
        'term' => $this->term->name,
        'unused' => [],
        'wrong' => 0,
        'errors' => [],
        'count' => 3,
        'unchecked' => ['time' => 1, 'room' => 1, 'size' => 1, 'groups' => 0, 'lecturers' => 2],
        'new' => [
            'courses' => [['name' => 'MK102 Statistika', 'similar' => null]],
            'groups' => [
                ['name' => 'TPL A', 'semester' => 3, 'parent' => null, 'similar' => null],
                ['name' => 'TPL A P1', 'semester' => 3, 'parent' => 'TPL A', 'similar' => null],
                ['name' => 'TPL B', 'semester' => 3, 'parent' => null, 'similar' => null],
            ],
            'lecturers' => [['name' => 'Dr. Ani Contoh, S.T., M.T.', 'similar' => null]],
            'facilities' => ['40 komputer'],
        ],
        'notes' => [],
    ])
        ->and(checkedSchedule()['classes'][1])->toBe([
            'line' => 3, 'code' => 'MK101', 'course' => 'Basis Data', 'kind' => 'practical', 'groups' => [['TPL A P1', 3]], 'size' => null,
            'day' => 5, 'start' => 780, 'minutes' => 100, 'weeks' => '1–7', 'online' => false, 'room' => 'CLB 1.01', 'place' => 'Cilibende',
        ])
        ->and(array_column(checkedSchedule()['classes'], 'weeks'))->toBe([null, '1–7', null])
        ->and(Schedule::count())->toBe(1)
        ->and(Course::count())->toBe(1)
        ->and(StudentGroup::count())->toBe(0);

    $saved = saveSchedule('Vokasi, versi awal')->assertSessionHasNoErrors();

    $schedule = Schedule::firstWhere('name', 'Vokasi, versi awal');
    $saved->assertRedirect("/schedules/{$schedule->id}");
    [$lecture, $practical, $recitation] = $schedule->classes()->with(['course', 'groups.parent', 'lecturers', 'facilities'])->orderBy('id')->get();
    expect($schedule->term->is($this->term))->toBeTrue()
        ->and($schedule->creator->is($this->scheduler))->toBeTrue()
        ->and($schedule->synthetic)->toBeFalse()
        ->and($lecture->course->is($known))->toBeTrue()
        ->and($lecture->only(['kind', 'units', 'minutes', 'size', 'day', 'start_minute', 'room_id', 'zone_id', 'delivery', 'weeks', 'room_types']))->toBe([
            'kind' => ClassKind::Lecture, 'units' => 2, 'minutes' => 100, 'size' => 40, 'day' => 1, 'start_minute' => 480,
            'room_id' => $this->world->here->id, 'zone_id' => null, 'delivery' => Delivery::OnSite, 'weeks' => Weeks::ALL, 'room_types' => [],
        ])
        ->and($lecture->lecturers->pluck('name')->all())->toBe(['Dr. Ani Contoh, S.T., M.T.'])
        ->and($practical->only(['kind', 'minutes', 'day', 'start_minute', 'room_types']))->toBe([
            'kind' => ClassKind::Practical, 'minutes' => 100, 'day' => 5, 'start_minute' => 780, 'room_types' => ['computer_lab', 'studio'],
        ])
        ->and(Weeks::list($practical->weeks))->toBe([1, 2, 3, 4, 5, 6, 7])
        ->and($practical->groups->sole()->parent->name)->toBe('TPL A')
        ->and($practical->facilities->pluck('name')->all())->toBe(['40 komputer'])
        ->and($recitation->groups->pluck('name')->all())->toBe(['TPL A', 'TPL B'])
        ->and($recitation->only(['day', 'start_minute', 'room_id', 'minutes']))->toBe(['day' => null, 'start_minute' => null, 'room_id' => null, 'minutes' => 50])
        ->and(checkedSchedule())->toBeNull();

    $entry = Activity::sole();
    expect($entry->subject->is($schedule))->toBeTrue()
        ->and($entry->causer->is($this->scheduler))->toBeTrue()
        ->and($entry->properties->all())->toBe(['name' => 'Vokasi, versi awal', 'source' => 'import'])
        ->and($entry->attribute_changes['attributes'])->toBe(['name' => 'Vokasi, versi awal', 'term' => $this->term->name, 'classes' => 3]);
});

it('checks the new schedule right away', function () {
    importedClasses([classLine(), classLine(['kode_mk' => 'MK102', 'nama_mk' => 'Statistika', 'ruang' => 'BRN 2.02'])]);

    $audit = Schedule::firstWhere('name', 'Vokasi')->result;
    expect($audit->status)->toBe(AuditStatus::Done)
        ->and($audit->starter->is($this->scheduler))->toBeTrue()
        ->and($audit->summary['rules'])->toBe(['GROUP_OVERLAP' => 1]);
});

it('knows times as Excel keeps them', function () {
    $time = fn (float $part): Cell => new Cell\NumericCell($part, (new Style)->withFormat('hh:mm'));
    $cells = Row::fromValues(array_values(classLine()))->cells;
    $cells[9] = $time(8.5 / 24);
    // "10.10" that became a number.
    $cells[10] = new Cell\NumericCell(10.1, null);

    uploadSchedule(TestFile::excel(['Petunjuk' => [], 'Jadwal' => [Row::fromValues(CLASS_COLUMNS), new Row($cells)]]))->assertSessionHasNoErrors();

    expect(checkedSchedule()['errors'])->toBe([])
        ->and(checkedSchedule()['classes'][0])->toMatchArray(['line' => 2, 'start' => 510, 'minutes' => 100]);
});

it('says what to do when Excel made a date of the weeks', function () {
    $cells = Row::fromValues(array_values(classLine()))->cells;
    $cells[14] = Cell::fromValue(new DateTimeImmutable('2026-07-01'), (new Style)->withFormat('d-mmm'));

    uploadSchedule(TestFile::excel(['Jadwal' => [Row::fromValues(CLASS_COLUMNS), new Row($cells)]]));

    expect(checkedSchedule()['errors'])->toBe([[
        'line' => 2,
        'code' => 'MK101',
        'column' => 'minggu',
        'message' => 'Excel membaca isi sel ini sebagai tanggal atau rumus yang salah. Ubah format selnya menjadi Teks, lalu ketik lagi.',
    ]]);
});

it('knows places in a room, in the field and online', function () {
    $this->world->here->aliases()->create(['code' => 'LAB-1']);
    $pond = $this->world->campus('Dramaga', 'KOLAM');

    $classes = importedClasses([
        classLine(['ruang' => 'clb  1.01']),
        classLine(['ruang' => 'lab-1', 'hari' => 'Selasa']),
        classLine(['ruang' => 'Daring', 'hari' => 'Rabu']),
        classLine(['ruang' => 'Lapangan: dramaga kolam', 'hari' => 'Kamis']),
    ]);

    expect(array_map(fn (ClassSession $class): array => [$class->delivery, $class->room_id, $class->zone_id], $classes))->toBe([
        [Delivery::OnSite, $this->world->here->id, null],
        [Delivery::OnSite, $this->world->here->id, null],
        [Delivery::Online, null, null],
        [Delivery::Field, null, $pond->id],
    ]);
});

it('knows lecturers by their code or name, and the weeks in which they come', function () {
    $ani = Lecturer::factory()->create(['code' => 'D-01', 'name' => 'Ani Contoh, M.T.']);
    $budi = Lecturer::factory()->create(['code' => null, 'name' => 'Budi Contoh']);

    [$class] = importedClasses([classLine(['dosen' => "d-01 (1-7); budi  contoh (9-15)\nCitra Contoh (koordinator)"])]);

    expect($class->lecturers->mapWithKeys(fn (Lecturer $lecturer): array => [$lecturer->name => $lecturer->getRelation('pivot')->weeks])->all())->toBe([
        'Ani Contoh, M.T.' => Weeks::of([1, 2, 3, 4, 5, 6, 7]),
        'Budi Contoh' => Weeks::of([9, 10, 11, 12, 13, 14, 15]),
        // Nobody writes weeks as a word like this, so it belongs to the name.
        'Citra Contoh (koordinator)' => null,
    ])
        ->and(Lecturer::count())->toBe(3)
        ->and($ani->fresh()->name)->toBe('Ani Contoh, M.T.')
        ->and($budi->fresh()->code)->toBeNull();
});

it('uses groups of this semester that exist, and gives a new class its practical groups', function () {
    $program = $this->world->group('TPL');
    $halves = [$this->world->group('TPL A P1'), $this->world->group('TPL A P2', $program)];
    // Someone put this one in another place, or it is of another year.
    $others = [$this->world->group('TPL A P3', $this->world->group('Asing')), $this->world->group('TPL A P1', semester: 5)];
    StudentGroup::factory()->create(['name' => 'TPL A', 'semester' => 3]);
    Activity::query()->delete();

    [, $class] = importedClasses([classLine(['jenis' => 'praktikum', 'kelompok' => 'tpl a p1']), classLine(['hari' => 'Selasa'])]);

    $new = $class->groups->sole();
    expect($new->only(['term_id', 'name', 'semester', 'parent_id']))->toBe(['term_id' => $this->term->id, 'name' => 'TPL A', 'semester' => 3, 'parent_id' => $program->id])
        ->and(array_map(fn (StudentGroup $group): ?string => $group->fresh()->parent?->name, [...$halves, ...$others]))->toBe(['TPL A', 'TPL A', 'Asing', null])
        ->and(StudentGroup::where('term_id', $this->term->id)->count())->toBe(7)
        // The log says that groups changed that were there before.
        ->and(Activity::where('subject_type', 'student_group')->orderBy('id')->get()->map(fn (Activity $entry): array => $entry->attribute_changes->all())->all())->toEqual([
            ['old' => ['parent' => null], 'attributes' => ['parent' => 'TPL A']],
            ['old' => ['parent' => 'TPL'], 'attributes' => ['parent' => 'TPL A']],
        ]);
});

it('says which known name a new one looks like', function () {
    Course::factory()->create(['code' => 'MK101', 'name' => 'Basis Data']);
    Course::factory()->create(['code' => 'MK555', 'name' => 'Kalkulus']);
    Lecturer::factory()->create(['name' => 'Dr. Ani Contoh, S.T.']);
    $this->world->group('TPL A');

    uploadSchedule([
        classLine(['kode_mk' => 'MK-101', 'kelompok' => 'TPL-A', 'dosen' => 'Ani Contoh']),
        classLine(['kode_mk' => 'MK777', 'nama_mk' => 'Kalkulus', 'kelompok' => 'TPL B', 'dosen' => 'Ani Cantoh; Dodi Contoh']),
    ]);

    expect(checkedSchedule()['new'])->toBe([
        'courses' => [
            ['name' => 'MK-101 Basis Data', 'similar' => 'MK101 Basis Data'],
            // Programmes can have courses of their own with the same name.
            ['name' => 'MK777 Kalkulus', 'similar' => null],
        ],
        'groups' => [
            ['name' => 'TPL-A', 'semester' => 3, 'parent' => null, 'similar' => 'TPL A'],
            ['name' => 'TPL B', 'semester' => 3, 'parent' => null, 'similar' => null],
        ],
        'lecturers' => [
            ['name' => 'Ani Cantoh', 'similar' => 'Dr. Ani Contoh, S.T.'],
            ['name' => 'Ani Contoh', 'similar' => 'Dr. Ani Contoh, S.T.'],
            ['name' => 'Dodi Contoh', 'similar' => null],
        ],
        'facilities' => [],
    ]);
});

it('explains every mistake', function (array $values, array $messages) {
    Lecturer::factory()->count(2)->create(['name' => 'Budi Contoh']);

    expect(mistakesIn($values))->toBe($messages)
        ->and(Schedule::count())->toBe(1);
    saveSchedule()->assertSessionHasErrors('fingerprint');
    expect(Schedule::count())->toBe(1);
})->with([
    'nothing filled in but the size' => [
        [...array_fill_keys(CLASS_COLUMNS, ''), 'peserta' => '40'],
        ['kode_mk' => 'Belum diisi.', 'nama_mk' => 'Belum diisi.', 'jenis' => 'Belum diisi.', 'sks' => 'Isi SKS, atau isi jam mulai dan jam selesai.'],
    ],
    'words that are not in the template' => [
        ['jenis' => 'seminar', 'hari' => 'besok', 'jenis_ruang' => 'kelas, aula'],
        [
            'jenis' => 'Pilih salah satu: kuliah, praktikum, responsi.',
            'hari' => 'Pilih salah satu: Senin, Selasa, Rabu, Kamis, Jumat, Sabtu, Minggu.',
            'jenis_ruang' => 'Pilih dari: kelas, auditorium, lab komputer, laboratorium, studio, rapat, lapangan, lainnya.',
        ],
    ],
    'numbers' => [
        ['sks' => 'dua', 'semester' => '15', 'peserta' => '0'],
        ['sks' => 'Isi dengan angka bulat.', 'semester' => 'Harus antara 1 dan 14.', 'peserta' => 'Harus antara 1 dan 5000.'],
    ],
    'long texts' => [
        ['kode_mk' => str_repeat('A', 21), 'nama_mk' => str_repeat('b', 151), 'kelompok' => str_repeat('C', 61), 'dosen' => str_repeat('d', 121)],
        ['kode_mk' => 'Paling panjang 20 huruf.', 'nama_mk' => 'Paling panjang 150 huruf.', 'kelompok' => 'Paling panjang 60 huruf.', 'dosen' => 'Paling panjang 120 huruf.'],
    ],
    'a group without a semester' => [['semester' => ''], ['semester' => 'Isi semester kelompok ini.']],
    'a time without a day' => [['hari' => ''], ['hari' => 'Isi harinya, atau kosongkan juga jamnya.']],
    'a day without a time' => [['jam_mulai' => ''], ['jam_mulai' => 'Isi jam mulainya, atau kosongkan juga harinya.']],
    'an end without a start' => [['jam_mulai' => '', 'jam_selesai' => '09:40'], ['jam_mulai' => 'Isi jam mulainya, atau kosongkan juga harinya.']],
    'a time that nobody can read' => [['jam_mulai' => 'pagi', 'jam_selesai' => '25:00'], ['jam_mulai' => 'Tulis jam seperti 08:00.', 'jam_selesai' => 'Tulis jam seperti 08:00.']],
    'an end before the start' => [['jam_selesai' => '08:00'], ['jam_selesai' => 'Harus setelah jam mulai.']],
    'until after midnight' => [['jam_mulai' => '23:00'], ['jam_mulai' => 'Kelas ini selesai setelah tengah malam.']],
    'a room that is written in another way' => [['ruang' => 'CLB1.01'], ['ruang' => 'Tidak ada ruang CLB1.01. Mungkin maksud Anda CLB 1.01.']],
    'a room that nobody knows' => [['ruang' => 'XYZ'], ['ruang' => 'Tidak ada ruang XYZ. Tambahkan dulu di halaman Ruang, atau kosongkan sel ini.']],
    'a field that nobody knows' => [['ruang' => 'lapangan: Bulan'], ['ruang' => 'Tidak ada "Bulan" di peta. Tulis kampus dan zonanya, misalnya "lapangan: Cilibende".']],
    'a field without a place' => [['ruang' => 'lapangan'], ['ruang' => 'Tidak ada "" di peta. Tulis kampus dan zonanya, misalnya "lapangan: Cilibende".']],
    'a week without classes' => [['minggu' => '1-16'], ['minggu' => 'Tulis minggu kalender, misalnya 1-7, 9-15. Minggu 8 adalah UTS. Kosongkan kalau setiap minggu.']],
    'weeks of a lecturer without classes' => [['dosen' => 'Ani Contoh (1-14)'], ['dosen' => 'Minggu untuk Ani Contoh tidak jelas. Tulis minggu kalender, misalnya (1-7). Minggu 8 adalah UTS.']],
    'a lecturer who never comes' => [['dosen' => 'Ani Contoh (9-15)', 'minggu' => '1-7'], ['dosen' => 'Tidak ada kelas ini di minggu untuk Ani Contoh.']],
    'two lecturers with this name' => [['dosen' => 'budi contoh'], ['dosen' => 'Ada 2 dosen bernama budi contoh. Tulis kodenya.']],
]);

it('compares the lines of a file with each other', function () {
    uploadSchedule([
        classLine(),
        classLine(['hari' => 'Selasa']),
        classLine(['nama_mk' => 'Statistika']),
        classLine(['kode_mk' => 'mk101', 'nama_mk' => 'basis  data', 'hari' => 'Rabu']),
        classLine(['nama_mk' => '', 'hari' => 'Kamis']),
        classLine(),
    ]);

    expect(array_map(fn (array $error): array => [$error['line'], $error['column'], $error['message']], checkedSchedule()['errors']))->toBe([
        [4, 'nama_mk', 'Di baris 2, MK101 bernama "Basis Data". Satu kode hanya untuk satu mata kuliah.'],
        [7, 'kode_mk', 'Baris ini sama persis dengan baris 2. Hapus salah satunya.'],
    ]);
});

it('gives hints that nobody has to follow', function () {
    Course::factory()->create(['code' => 'MK200', 'name' => 'Ilmu Tanah']);

    uploadSchedule([
        classLine(['jam_selesai' => '10:00']),
        classLine(['kelompok' => 'TPL B']),
        classLine(['jenis' => 'praktikum', 'sks' => '1', 'kelompok' => 'TPL A P1', 'hari' => 'Selasa']),
        classLine(['kode_mk' => 'MK200', 'nama_mk' => 'Dasar Ilmu Tanah', 'kelompok' => 'TPL A', 'hari' => 'Rabu']),
        classLine(['kode_mk' => 'MK200', 'nama_mk' => 'Dasar Ilmu Tanah', 'kelompok' => 'TPL C', 'hari' => 'Kamis']),
        // Without a room nobody can say that they are together.
        classLine(['kode_mk' => 'MK200', 'nama_mk' => '', 'kelompok' => 'TPL D', 'hari' => 'Jumat', 'ruang' => '']),
        classLine(['kode_mk' => 'MK200', 'nama_mk' => '', 'kelompok' => 'TPL E', 'hari' => 'Jumat', 'ruang' => '']),
        classLine(['jam_selesai' => '09:40', 'hari' => 'Sabtu', 'kelompok' => 'TPL A']),
        classLine(['jam_selesai' => '09:40', 'hari' => 'Sabtu', 'kelompok' => 'TPL B']),
    ]);

    expect(checkedSchedule())->toMatchArray(['wrong' => 0, 'notes' => [
        ['line' => 2, 'text' => '2 SKS kuliah biasanya 100 menit, di sini 120 menit.'],
        ['line' => 5, 'text' => 'MK200 sudah dikenal sebagai "Ilmu Tanah". Nama itu yang dipakai.'],
        ['line' => 9, 'text' => 'Baris 9 dan 10 memakai mata kuliah, jam, dan ruang yang sama. Kalau itu satu kelas gabungan, tulis semua kelompoknya di satu baris.'],
    ]]);

    saveSchedule()->assertSessionHasNoErrors();
    expect(Course::firstWhere('code', 'MK200')->name)->toBe('Ilmu Tanah');
});

it('makes a schedule of its own every time', function () {
    importedClasses([classLine(['dosen' => 'Ani Contoh', 'fasilitas' => 'AC'])]);
    $count = fn (): array => [Course::count(), StudentGroup::count(), Lecturer::count(), Facility::count()];
    $before = $count();

    uploadSchedule([classLine(['dosen' => 'Ani Contoh', 'fasilitas' => 'ac'])]);
    expect(checkedSchedule()['new'])->toBe(['courses' => [], 'groups' => [], 'lecturers' => [], 'facilities' => []]);

    saveSchedule('vokasi')->assertSessionHasErrors(['name' => 'Semester ini sudah punya jadwal dengan nama itu.']);
    saveSchedule('')->assertSessionHasErrors('name');
    expect(Schedule::count())->toBe(2);

    saveSchedule('Vokasi 2')->assertSessionHasNoErrors();
    expect(Schedule::count())->toBe(3)
        ->and($count())->toBe($before)
        ->and(ClassSession::count())->toBe(2);
});

it('checks again before saving, because a room may be gone by then', function () {
    $room = $this->world->room($this->world->cilibende, 'CLB 3.01');
    uploadSchedule([classLine(['ruang' => 'CLB 3.01'])]);
    $seen = checkedSchedule()['fingerprint'];
    $room->delete();

    saveSchedule(seen: $seen)->assertRedirect('/schedules/import')->assertSessionHasErrors([
        'fingerprint' => 'Ada data yang berubah setelah file ini diperiksa, jadi belum ada yang disimpan. Lihat hasil yang baru, lalu simpan lagi.',
    ]);

    expect(Schedule::count())->toBe(1)
        ->and(checkedSchedule()['wrong'])->toBe(1);
});

it('asks for the file again when it is gone, or its semester', function () {
    uploadSchedule([classLine()]);
    $seen = checkedSchedule()['fingerprint'];
    $this->delete('/schedules/import')->assertRedirect('/schedules/import');
    saveSchedule(seen: $seen)->assertRedirect('/schedules/import')->assertSessionHasNoErrors();
    expect(checkedSchedule())->toBeNull();

    uploadSchedule([classLine()]);
    $this->world->schedule->delete();
    $this->term->delete();
    expect(checkedSchedule())->toBeNull();
    saveSchedule(seen: $seen)->assertRedirect('/schedules/import')->assertSessionHasNoErrors();
    uploadSchedule([classLine()])->assertSessionHasErrors('term_id');
    expect(Schedule::count())->toBe(0);
});

it('needs the same number of queries for a long file', function () {
    $count = function (int $rows): array {
        $queries = [];
        foreach ([fn () => checkedSchedule(), fn () => saveSchedule("Jadwal {$rows}", checkedSchedule()['fingerprint'])] as $step) {
            uploadSchedule(array_map(fn (int $number): array => classLine([
                'kode_mk' => "K{$rows}-{$number}", 'nama_mk' => "Kuliah {$number}", 'kelompok' => "K{$rows} {$number}; K{$rows} {$number} P1",
                'dosen' => "Dosen {$rows} {$number}", 'fasilitas' => 'AC',
            ]), range(1, $rows)));
            DB::flushQueryLog();
            DB::enableQueryLog();
            $step();
            $queries[] = count(DB::getQueryLog());
        }

        return $queries;
    };
    // One facility is new the first time, and its own query is fine.
    Facility::create(['name' => 'AC']);

    expect($count(30))->toBe($count(3));
});
