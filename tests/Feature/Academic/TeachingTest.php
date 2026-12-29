<?php

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;

it('knows a course by its code, whatever the capitals', function () {
    Course::factory()->create(['code' => 'TPL101']);

    expect(fn () => Course::factory()->create(['code' => 'tpl101']))->toThrow(UniqueConstraintViolationException::class);
});

it('lets lecturers share a name, but not a code', function () {
    Lecturer::factory()->count(2)->create(['code' => null, 'name' => 'Ani Contoh']);
    Lecturer::factory()->create(['code' => 'D01', 'name' => 'Ani Contoh']);

    expect(Lecturer::count())->toBe(3)
        ->and(fn () => Lecturer::factory()->create(['code' => 'd01']))->toThrow(UniqueConstraintViolationException::class);
});

it('has one group with a name in each semester of a term', function (?int $semester) {
    $term = Term::factory()->create();
    StudentGroup::factory()->for($term)->create(['semester' => $semester, 'name' => 'TPL A']);
    StudentGroup::factory()->for($term)->create(['semester' => 5, 'name' => 'TPL A']);
    StudentGroup::factory()->create(['semester' => $semester, 'name' => 'TPL A']);

    expect(fn () => StudentGroup::factory()->for($term)->create(['semester' => $semester, 'name' => 'tpl a']))
        ->toThrow(UniqueConstraintViolationException::class);
})->with([3, null]);

it('names a group with its semester', function () {
    expect(StudentGroup::factory()->make(['semester' => 3, 'name' => 'TPL A P1'])->label())->toBe('TPL A P1, semester 3')
        ->and(StudentGroup::factory()->make(['semester' => null, 'name' => 'PPKU 12'])->label())->toBe('PPKU 12');
});

it('keeps practical groups when their class is deleted', function () {
    $class = StudentGroup::factory()->create(['name' => 'TPL A']);
    $practical = StudentGroup::factory()->for($class->term)->create(['name' => 'TPL A P1', 'parent_id' => $class->id]);

    expect($class->children->modelKeys())->toBe([$practical->id]);

    $class->delete();
    expect($practical->refresh()->parent_id)->toBeNull();
});

it('only takes times of a lecturer that end after they start', function () {
    $times = Lecturer::factory()->create()->times();
    $times->create(['term_id' => Term::factory()->create()->id, 'day' => 1, 'from' => '08:00', 'until' => '10:00']);

    expect(fn () => $times->create(['term_id' => Term::sole()->id, 'day' => 1, 'from' => '10:00', 'until' => '10:00']))
        ->toThrow(QueryException::class);
});
