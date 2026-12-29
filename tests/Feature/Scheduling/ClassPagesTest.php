<?php

use App\Academic\Models\Course;
use App\Academic\Models\Facility;
use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Enums\Role;
use App\Models\User;
use App\Scheduling\Actions\SaveClasses;
use App\Scheduling\Import\ScheduleFile;
use App\Scheduling\Import\ScheduleFileCheck;
use App\Scheduling\Import\ScheduleFileRow;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Support\Table\Table;
use App\Validation\Weeks;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\Feature\Scheduling\World;

beforeEach(function () {
    $this->world = new World;
    $this->schedule = $this->world->schedule;
    $this->address = "/schedules/{$this->schedule->id}/classes";
    $this->scheduler = User::factory()->withRole(Role::Scheduler)->create();

    $this->course = Course::factory()->create(['code' => 'TPL101', 'name' => 'Basis Data']);
    $this->group = $this->world->group('TPL A');
    $this->ani = Lecturer::factory()->create(['code' => 'D-01', 'name' => 'Ani Contoh, M.T.']);
    $this->budi = Lecturer::factory()->create(['name' => 'Budi Contoh']);
    Facility::create(['name' => 'Proyektor']);
});

/** A lecture on Monday morning, as a line of a file. */
const LECTURE_LINE = [
    'kode_mk' => 'TPL101', 'jenis' => 'kuliah', 'sks' => '2', 'semester' => '3', 'kelompok' => 'TPL A',
    'dosen' => 'Ani Contoh, M.T.', 'hari' => 'Senin', 'jam_mulai' => '08:00', 'ruang' => 'CLB 1.01',
];

/** The same lecture, as the form sends it. */
const LECTURE_FORM = [
    'code' => 'TPL101', 'course' => '', 'kind' => 'lecture', 'units' => '2',
    'groups' => ['TPL A, semester 3'], 'size' => '', 'lecturers' => [['name' => 'Ani Contoh, M.T.', 'weeks' => '']],
    'day' => '1', 'start' => '08:00', 'minutes' => '', 'weeks' => '',
    'delivery' => 'on_site', 'room' => 'CLB 1.01', 'zone_id' => '', 'room_types' => [], 'facilities' => [],
];

/**
 * What a file means with only this line in it.
 *
 * @param  array<string, string>  $cells
 */
function classInFile(array $cells): ScheduleFileRow
{
    $empty = array_fill_keys(ScheduleFile::template()->columns, '');

    return app(ScheduleFileCheck::class)
        ->handle(new Table('Uji.csv', [2 => [...$empty, ...LECTURE_LINE, ...$cells]]), test()->schedule->term)->rows[0];
}

/** @param  array<string, mixed>  $values  What is different from the lecture above */
function addClass(array $values = []): TestResponse
{
    return test()->actingAs(test()->scheduler)->from(test()->address.'/create')->post(test()->address, [...LECTURE_FORM, ...$values]);
}

/** @return array<string, mixed> What the form shows of a class, with the names under which it sends them */
function classInForm(ClassSession $class): array
{
    return test()->actingAs(test()->scheduler)->get(test()->address."/{$class->id}/edit")->assertOk()->inertiaProps('class');
}

/** @param  array<string, mixed>  $values  What someone changes in the form */
function changeClass(ClassSession $class, array $values): TestResponse
{
    return test()->from(test()->address."/{$class->id}/edit")
        ->put(test()->address."/{$class->id}", [...classInForm($class), ...$values]);
}

/** @return array<string, mixed> Everything about a class, except its number and when it was saved */
function everythingAbout(ClassSession $class): array
{
    return [
        ...Arr::except($class->refresh()->attributesToArray(), ['id', 'schedule_id', 'created_at', 'updated_at']),
        'course' => $class->course->only(['code', 'name']),
        'groups' => $class->groups->map->label()->all(),
        'lecturers' => $class->lecturers->map(fn (Lecturer $lecturer): array => [$lecturer->name, $lecturer->getRelation('pivot')->weeks])->all(),
        'facilities' => $class->facilities->pluck('name')->all(),
    ];
}

it('is only for people who manage schedules', function (Role $role) {
    $class = $this->world->class();
    $this->actingAs(User::factory()->withRole($role)->create());

    $this->get($this->address)->assertForbidden();
    $this->get("{$this->address}/create")->assertForbidden();
    $this->post($this->address, LECTURE_FORM)->assertForbidden();
    $this->get("{$this->address}/{$class->id}/edit")->assertForbidden();
    $this->put("{$this->address}/{$class->id}", LECTURE_FORM)->assertForbidden();
    $this->delete("{$this->address}/{$class->id}")->assertForbidden();
    expect(ClassSession::sole()->is($class))->toBeTrue()->and(Activity::count())->toBe(0);
})->with([Role::Student, Role::Lecturer, Role::DepartmentAdmin, Role::RoomManager, Role::SuperAdmin]);

describe('a class from the form', function () {
    it('means the same as in a file', function (array $cells, array $form) {
        $this->world->group('TPL B');

        addClass($form)->assertSessionHasNoErrors();
        $fromForm = everythingAbout(ClassSession::sole());

        $line = classInFile($cells);
        expect($line->errors)->toBe([]);
        app(SaveClasses::class)->handle($this->schedule, [[$line->class, $fromFile = new ClassSession]]);
        expect($fromForm)->toBe(everythingAbout($fromFile));
    })->with([
        'with everything that is usual' => [[], []],
        'that is shorter than its SKS say' => [['jam_selesai' => '09:00'], ['minutes' => '60']],
        'without SKS' => [['sks' => '', 'jam_selesai' => '09:30'], ['units' => '', 'minutes' => '90']],
        'without a time' => [['hari' => '', 'jam_mulai' => ''], ['day' => '', 'start' => '']],
        'without a room' => [['ruang' => ''], ['room' => '']],
        'without a group or a lecturer' => [['kelompok' => '', 'dosen' => ''], ['groups' => [''], 'lecturers' => [['name' => '', 'weeks' => '']]]],
        'online' => [['ruang' => 'daring'], ['delivery' => 'online', 'room' => '']],
        'in the field' => [
            fn () => ['ruang' => 'lapangan: Baranangsiang'],
            fn () => ['delivery' => 'field', 'room' => '', 'zone_id' => (string) test()->world->baranangsiang->id],
        ],
        'in some weeks' => [['minggu' => '1-7, 9'], ['weeks' => '1-7, 9']],
        'in the odd weeks' => [['minggu' => 'ganjil'], ['weeks' => 'ganjil']],
        'for two groups together' => [['kelompok' => 'TPL A, TPL B', 'peserta' => '76'], ['groups' => ['TPL A, semester 3', '', 'tpl b'], 'size' => '76']],
        'of lecturers who divide the weeks' => [
            ['dosen' => 'Ani Contoh, M.T. (1-7); Budi Contoh (9-15)'],
            ['lecturers' => [['name' => 'Ani Contoh, M.T.', 'weeks' => '1-7'], ['name' => 'budi contoh', 'weeks' => '9-15']]],
        ],
        'of a lecturer with a code' => [['dosen' => 'd-01'], ['lecturers' => [['name' => 'd-01', 'weeks' => '']]]],
        'of the same lecturer in two rows' => [
            ['dosen' => 'Budi Contoh (1-3); Budi Contoh (9)'],
            ['lecturers' => [['name' => 'Budi Contoh', 'weeks' => '1-3'], ['name' => 'Budi Contoh', 'weeks' => '9']]],
        ],
        'that needs a certain room' => [
            ['jenis' => 'praktikum', 'sks' => '1', 'jenis_ruang' => 'lab komputer, studio', 'fasilitas' => 'proyektor'],
            ['kind' => 'practical', 'units' => '1', 'room_types' => ['computer_lab', 'studio'], 'facilities' => ['Proyektor']],
        ],
        'of a new course' => [['kode_mk' => 'TPL999', 'nama_mk' => 'Statistika'], ['code' => 'TPL999', 'course' => 'Statistika']],
        'of a known course with other capitals' => [['kode_mk' => 'tpl101', 'nama_mk' => 'basis data'], ['code' => 'tpl101', 'course' => 'Nama lain']],
    ]);

    it('is refused for the same mistakes as in a file', function (array $cells, array $form, array $fields, ?string $message = null) {
        Lecturer::factory()->create(['name' => 'Budi Contoh']);

        $mistakes = classInFile($cells)->errors;
        addClass($form)->assertRedirect("{$this->address}/create")->assertSessionHasErrors();

        $errors = Arr::map(session('errors')->getMessages(), fn (array $messages): string => $messages[0]);
        expect(array_keys($mistakes))->toBe(array_keys($fields))
            ->and(array_keys($errors))->toEqualCanonicalizing(array_values($fields))
            ->and(ClassSession::count())->toBe(0)
            ->and(Course::count())->toBe(1);
        if ($message !== null) {
            expect([...array_values($mistakes), ...array_values($errors)])->toBe([$message, $message]);
        }
    })->with([
        'nothing filled in' => [
            array_fill_keys(array_keys(LECTURE_LINE), ''),
            ['code' => '', 'units' => '', 'groups' => [], 'lecturers' => [], 'kind' => '', 'day' => '', 'start' => '', 'room' => ''],
            ['kode_mk' => 'code', 'nama_mk' => 'course', 'jenis' => 'kind', 'sks' => 'units'],
        ],
        'a new course without a name' => [['kode_mk' => 'TPL999'], ['code' => 'TPL999'], ['nama_mk' => 'course']],
        'numbers out of range' => [['sks' => '13', 'peserta' => '0'], ['units' => '13', 'size' => '0'], ['sks' => 'units', 'peserta' => 'size']],
        'long texts' => [
            ['kode_mk' => str_repeat('A', 21), 'nama_mk' => str_repeat('b', 151)],
            ['code' => str_repeat('A', 21), 'course' => str_repeat('b', 151)],
            ['kode_mk' => 'code', 'nama_mk' => 'course'],
        ],
        'a time without a day' => [['hari' => ''], ['day' => ''], ['hari' => 'day'], 'Isi harinya, atau kosongkan juga jamnya.'],
        'a day without a time' => [['jam_mulai' => ''], ['start' => ''], ['jam_mulai' => 'start'], 'Isi jam mulainya, atau kosongkan juga harinya.'],
        'neither SKS nor a length' => [['sks' => ''], ['units' => ''], ['sks' => 'units']],
        'until after midnight' => [['jam_mulai' => '23:00'], ['start' => '23:00'], ['jam_mulai' => 'start'], 'Kelas ini selesai setelah tengah malam.'],
        'a room that is written in another way' => [
            ['ruang' => 'CLB1.01'], ['room' => 'CLB1.01'], ['ruang' => 'room'], 'Tidak ada ruang CLB1.01. Mungkin maksud Anda CLB 1.01.',
        ],
        'a room that nobody knows' => [
            ['ruang' => 'XYZ'], ['room' => 'XYZ'], ['ruang' => 'room'], 'Tidak ada ruang XYZ. Tambahkan dulu di halaman Ruang, atau kosongkan.',
        ],
        'a field without a place' => [['ruang' => 'lapangan'], ['delivery' => 'field', 'room' => ''], ['ruang' => 'zone_id']],
        'a week without classes' => [
            ['minggu' => '1-16'], ['weeks' => '1-16'], ['minggu' => 'weeks'],
            'Tulis minggu kalender, misalnya 1-7, 9-15. Minggu 8 adalah UTS. Kosongkan kalau setiap minggu.',
        ],
        'weeks of a lecturer without classes' => [
            ['dosen' => 'Ani Contoh, M.T. (1-14)'], ['lecturers' => [['name' => 'Ani Contoh, M.T.', 'weeks' => '1-14']]], ['dosen' => 'lecturers.0.weeks'],
        ],
        'a lecturer who never comes' => [
            ['dosen' => 'Ani Contoh, M.T. (9-15)', 'minggu' => '1-7'],
            ['lecturers' => [['name' => 'Ani Contoh, M.T.', 'weeks' => '9-15']], 'weeks' => '1-7'],
            ['dosen' => 'lecturers.0.weeks'], 'Minggu untuk Ani Contoh, M.T. di luar minggu kelas ini.',
        ],
        'two lecturers with this name' => [
            ['dosen' => 'budi contoh'], ['lecturers' => [['name' => 'budi contoh', 'weeks' => '']]],
            ['dosen' => 'lecturers.0.name'], 'Nama budi contoh dipakai 2 dosen. Tulis kodenya.',
        ],
    ]);
});

it('says where to add what nobody knows yet, or what it was probably meant to be', function (array $form, string $field, string $message) {
    $this->world->group('TPL B');
    $this->world->group('TPL B', semester: 5);
    // In another term.
    StudentGroup::factory()->create(['name' => 'TPL Z', 'semester' => 3]);

    addClass($form)->assertSessionHasErrors([$field => $message]);

    expect(ClassSession::count())->toBe(0)->and(Lecturer::count())->toBe(2);
})->with([
    'a group' => [['groups' => ['TPL A, semester 3', 'TPL Z']], 'groups.1', 'Kelompok TPL Z belum ada di semester ini. Tambahkan dulu di halaman Kelompok.'],
    'a group that is written in another way' => [['groups' => ['TPL-A']], 'groups.0', 'Kelompok TPL-A belum ada di semester ini. Mungkin maksud Anda TPL A, semester 3?'],
    'a group that two years have' => [['groups' => ['TPL B']], 'groups.0', 'Ada 2 kelompok TPL B. Pilih yang dimaksud, misalnya TPL B, semester 3.'],
    'a lecturer' => [['lecturers' => [['name' => 'Citra Contoh', 'weeks' => '']]], 'lecturers.0.name', 'Dosen Citra Contoh belum ada. Tambahkan dulu di halaman Dosen.'],
    'a lecturer that is written in another way' => [['lecturers' => [['name' => 'Dr. Ani Conto', 'weeks' => '']]], 'lecturers.0.name', 'Dosen Dr. Ani Conto belum ada. Mungkin maksud Anda Ani Contoh, M.T.?'],
    'weeks without a lecturer' => [['lecturers' => [['name' => '', 'weeks' => '1-7']]], 'lecturers.0.name', 'Isi nama atau kode dosennya.'],
    'a facility' => [['facilities' => ['Kolam renang']], 'facilities.0', 'Pilihan fasilitas tidak ditemukan.'],
]);

it('takes a text that is missing as an empty one', function () {
    $this->actingAs($this->scheduler)->post($this->address, Arr::except(LECTURE_FORM, ['course', 'weeks', 'room']))->assertSessionHasNoErrors();

    expect(ClassSession::sole()->only(['weeks', 'room_id']))->toBe(['weeks' => Weeks::ALL, 'room_id' => null]);
});

it('adds a class, writes that down and checks the schedule again', function () {
    $answer = addClass(['lecturers' => [['name' => 'Ani Contoh, M.T.', 'weeks' => '1-7'], ['name' => 'Budi Contoh', 'weeks' => '9-15']]]);

    $class = ClassSession::sole();
    $answer->assertRedirect("/schedules/{$this->schedule->id}?class={$class->id}")
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kelas TPL101 Basis Data ditambahkan']);

    expect(Audit::sole()->only(['schedule_id', 'started_by']))->toBe(['schedule_id' => $this->schedule->id, 'started_by' => $this->scheduler->id])
        ->and(Audit::sole()->summary['classes'])->toBe(1);

    $entry = Activity::sole();
    expect($entry->only(['event', 'subject_type', 'subject_id', 'causer_id']))
        ->toBe(['event' => 'created', 'subject_type' => 'class', 'subject_id' => $class->id, 'causer_id' => $this->scheduler->id])
        ->and($entry->properties->all())->toBe(['name' => 'TPL101 Basis Data', 'schedule' => 'Contoh'])
        ->and($entry->attribute_changes['attributes'])->toEqual([
            'course' => 'TPL101 Basis Data',
            'kind' => 'lecture',
            'units' => 2,
            'groups' => [['TPL A', 3]],
            // Never by name: the log stays for two years.
            'lecturers' => [[$this->ani->id, '1–7'], [$this->budi->id, '9–15']],
            'time' => ['day' => 1, 'start' => 480, 'minutes' => 100],
            'place' => ['online' => false, 'room' => 'CLB 1.01', 'place' => 'Cilibende'],
            'room_types' => [],
            'facilities' => [],
        ]);
});

describe('the form of a class', function () {
    it('shows what is there, and changes nothing when someone saves just that', function (Closure $class) {
        $class = $class($this->world);
        $before = everythingAbout($class);

        $this->travel(1)->minutes();
        changeClass($class, [])->assertSessionHasNoErrors()->assertRedirect("/schedules/{$this->schedule->id}?class={$class->id}");

        expect(everythingAbout($class))->toBe($before)->and(Activity::count())->toBe(0);
    })->with([
        'a usual one' => [fn (World $world) => $world->class()],
        'with everything' => [function (World $world) {
            Lecturer::factory()->create(['code' => 'D-02', 'name' => 'Budi Contoh']);
            $class = $world->class([
                'kind' => 'practical', 'units' => 1, 'minutes' => 90, 'size' => 20, 'weeks' => Weeks::of([1, 3, 5]),
                'room_types' => ['computer_lab'], 'day' => 5, 'start' => '13:30',
            ], [$world->group('TPL A', semester: 5), $world->group('TPL B')], [test()->ani->id => Weeks::of([1, 3]), test()->budi->id => null]);
            test()->budi->update(['code' => 'D-03']);
            $class->facilities()->attach(Facility::sole());

            return $class;
        }],
        'without SKS' => [fn (World $world) => $world->class(['units' => null, 'minutes' => 100])],
        'without a time or a room' => [fn (World $world) => $world->class(['day' => null, 'start' => null, 'room_id' => null])],
        // For example after the rules got other minutes for each SKS.
        'without a time, and with a length of its own' => [fn (World $world) => $world->class(['day' => null, 'start' => null, 'minutes' => 75])],
        'online' => [fn (World $world) => $world->class(['room_id' => null, 'delivery' => 'online'])],
        'in the field' => [fn (World $world) => $world->class(['room_id' => null, 'delivery' => 'field', 'zone_id' => $world->baranangsiang->id])],
    ]);

    it('writes down what is different', function () {
        $class = $this->world->class(['course_id' => $this->course->id], [$this->group], [$this->ani, $this->budi]);

        changeClass($class, [
            'day' => '2', 'start' => '10:00', 'room' => 'BRN 2.02', 'lecturers' => [['name' => 'Budi Contoh', 'weeks' => '']],
        ])->assertSessionHasNoErrors()
            ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kelas TPL101 Basis Data tersimpan']);

        $entry = Activity::sole();
        expect($entry->event)->toBe('updated')
            ->and($entry->properties->all())->toBe(['name' => 'TPL101 Basis Data', 'schedule' => 'Contoh'])
            ->and($entry->attribute_changes->all())->toEqual([
                'old' => [
                    'lecturers' => [[$this->ani->id, null], [$this->budi->id, null]],
                    'time' => ['day' => 1, 'start' => 480, 'minutes' => 100],
                    'place' => ['online' => false, 'room' => 'CLB 1.01', 'place' => 'Cilibende'],
                ],
                'attributes' => [
                    'lecturers' => [[$this->budi->id, null]],
                    'time' => ['day' => 2, 'start' => 600, 'minutes' => 100],
                    'place' => ['online' => false, 'room' => 'BRN 2.02', 'place' => 'Baranangsiang'],
                ],
            ])
            ->and(Audit::sole()->started_by)->toBe($this->scheduler->id);
    });

    it('never overwrites a change that this person has not seen', function () {
        $class = $this->world->class();
        $seen = classInForm($class);
        $this->travel(1)->minutes();
        changeClass($class, ['units' => '3'])->assertSessionHasNoErrors();

        $this->put("{$this->address}/{$class->id}", [...$seen, 'units' => '1'])
            ->assertSessionHasErrors(['version' => __('common.changed_meanwhile')]);

        expect($class->refresh()->units)->toBe(3);
    });

    it('offers the names that are known in this semester', function () {
        $this->world->group('TPL A P1', $this->group);
        StudentGroup::factory()->create(['name' => 'Semester lain']);
        Lecturer::factory()->create(['code' => 'D-02', 'name' => 'Budi Contoh']);
        $this->budi->update(['code' => 'D-03']);

        $page = $this->actingAs($this->scheduler)->get("{$this->address}/create")->assertOk();

        expect($page->inertiaProps('class'))->toBeNull()
            ->and($page->inertiaProps('schedule'))->toBe(['id' => $this->schedule->id, 'name' => 'Contoh'])
            ->and($page->inertiaProps('options'))->toMatchArray([
                'courses' => [['code' => 'TPL101', 'name' => 'Basis Data']],
                'groups' => ['TPL A, semester 3', 'TPL A P1, semester 3'],
                // Only those who share a name need their code.
                'lecturers' => ['Ani Contoh, M.T.', 'Budi Contoh (D-02)', 'Budi Contoh (D-03)'],
                'facilities' => ['Proyektor'],
                'minutes' => ['lecture' => 50, 'practical' => 100, 'recitation' => 50],
            ])
            ->and(array_column($page->inertiaProps('options.rooms'), 'code'))->toBe(['BRN 2.02', 'CLB 1.01'])
            ->and(array_column($page->inertiaProps('options.zones'), 'name'))->toBe(['Baranangsiang', 'Cilibende']);
    });
});

it('deletes a class, writes that down and checks the schedule again', function () {
    [$recitation, $lecture] = $this->world->example($this->group);
    $this->world->check();

    $this->actingAs($this->scheduler)->delete("{$this->address}/{$lecture->id}")->assertRedirect($this->address)
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Kelas MK102 Statistika dihapus']);

    expect(ClassSession::sole()->is($recitation))->toBeTrue()
        ->and(Audit::count())->toBe(2)
        ->and($this->schedule->refresh()->result->summary)->toMatchArray(['classes' => 1, 'problems' => 0])
        ->and(Activity::sole()->only(['event', 'subject_type', 'subject_id']))->toBe(['event' => 'deleted', 'subject_type' => 'class', 'subject_id' => $lecture->id])
        ->and(Activity::sole()->attribute_changes['old']['course'])->toBe('MK102 Statistika');
});

it('goes to the list when someone else just deleted the class, or when it is in another schedule', function (string $method, string $path) {
    $gone = ClassSession::factory()->for(Schedule::factory()->for($this->schedule->term))->create();

    $this->actingAs($this->scheduler)->call($method, "{$this->address}/{$gone->id}{$path}")->assertRedirect($this->address)
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Data ini sudah dihapus orang lain.']);
    expect($gone->fresh())->not->toBeNull();
})->with([
    'and this one opens it' => ['GET', '/edit'],
    'and this one saves it' => ['PUT', ''],
    'and this one deletes it' => ['DELETE', ''],
]);

it('has no page for an address that is no number', function () {
    $this->actingAs($this->scheduler)->get("{$this->address}/apa/edit")->assertNotFound();
});
