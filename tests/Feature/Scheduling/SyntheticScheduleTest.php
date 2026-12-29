<?php

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\LecturerTime;
use App\Academic\Models\Room;
use App\Academic\Models\RoomBlock;
use App\Academic\Models\StudentGroup;
use App\Scheduling\Models\AuditViolation;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Scheduling\WeekText;
use App\Support\Csv;
use Illuminate\Support\Arr;
use Spatie\Activitylog\Models\Activity;

/**
 * The tool that invented the schedule has rules of its own, and wrote down
 * what they found. Two programs that agree on every person and every minute
 * are hardly both wrong.
 */
it('finds exactly the problems that were put into the invented schedule', function () {
    $this->artisan('lintas:seed')->assertSuccessful()->expectsOutputToContain('Added the invented schedule with 306 classes');

    $schedule = Schedule::where('synthetic', true)->sole();
    $lineOf = array_combine($schedule->classes()->orderBy('id')->pluck('id')->all(), range(2, 307));
    $names = Lecturer::pluck('name', 'id');

    $found = $schedule->result->violations->map(fn (AuditViolation $problem): array => [
        'rule' => $problem->rule->value,
        'level' => $problem->level->value,
        'first' => $lineOf[$problem->first_class_id],
        'second' => $lineOf[$problem->second_class_id] ?? '',
        'groups' => implode('; ', array_column($problem->details['groups'], 0)),
        'lecturers' => $names->only($problem->details['lecturers'])->sort()->implode('; '),
        'weeks' => $problem->weeks,
        'gap' => $problem->gap ?? '',
        'trip' => $problem->trip ?? '',
        'buffer' => $problem->buffer ?? '',
        'short' => $problem->shortfall ?? '',
    ]);
    $planted = collect(Csv::read(base_path('data/seed/schedule_problems.csv')))
        ->map(fn (array $row): array => [...Arr::except($row, 'note'), 'weeks' => WeekText::read($row['weeks'])]);

    $sorted = fn ($problems): array => $problems->map(fn (array $problem): string => implode(' | ', $problem))->sort()->values()->all();
    expect($sorted($found))->toBe($sorted($planted))
        ->and($planted->count())->toBeGreaterThan(40);
});

it('adds the invented schedule once, and it is nothing that a person changed', function () {
    $this->artisan('lintas:seed')->assertSuccessful();
    $counts = fn (): array => [Schedule::count(), ClassSession::count(), Lecturer::count(), StudentGroup::count(), LecturerTime::count(), RoomBlock::count()];

    // 36 classes of students with two halves each.
    expect($counts())->toBe([1, 306, 60, 108, 6, 3])
        ->and(Activity::count())->toBe(0);

    $this->artisan('lintas:seed')->assertSuccessful()->expectsOutputToContain('The invented schedule is already there');
    expect($counts())->toBe([1, 306, 60, 108, 6, 3]);

    // Someone deleted it. Then only the schedule itself has to come back.
    Schedule::sole()->delete();
    $this->artisan('lintas:seed')->assertSuccessful();
    expect($counts())->toBe([1, 306, 60, 108, 6, 3]);
});

it('removes everything that was invented, except what a real schedule uses', function () {
    $this->artisan('lintas:seed')->assertSuccessful();

    $lecturer = Lecturer::firstWhere('name', 'Dosen Fiktif 07');
    $group = StudentGroup::firstWhere(['name' => 'APK A P1', 'semester' => 3]);
    $room = Room::firstWhere('code', 'SIN-CLB-B1.01');
    $course = Course::firstWhere('code', 'SIN-APK301');
    $class = ClassSession::factory()->create(['course_id' => $course->id, 'room_id' => $room->id]);
    $class->groups()->attach($group);
    $class->lecturers()->attach([$lecturer->id, ($real = Lecturer::factory()->create())->id]);

    $this->artisan('lintas:seed', ['--no-invented' => true])->assertSuccessful()
        ->expectsOutputToContain('Removed the invented schedule')
        ->expectsOutputToContain('Removed 59 invented rooms. 1 is still in a schedule');

    expect(Schedule::pluck('id')->all())->toBe([$class->schedule_id])
        ->and(Lecturer::orderBy('id')->pluck('id')->all())->toBe([$lecturer->id, $real->id])
        ->and(Course::pluck('id')->all())->toBe([$course->id])
        ->and(Room::pluck('id')->all())->toBe([$room->id])
        // The class of students stays with its half, so both are still known as one.
        ->and(StudentGroup::orderBy('name')->pluck('name')->all())->toBe(['APK A', 'APK A P1'])
        ->and(Activity::count())->toBe(0);
});
