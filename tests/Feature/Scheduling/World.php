<?php

namespace Tests\Feature\Scheduling;

use App\Academic\Models\Course;
use App\Academic\Models\Lecturer;
use App\Academic\Models\Room;
use App\Academic\Models\StudentGroup;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Scheduling\Actions\StartAudit;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Support\Clock;
use App\Travel\Models\TravelRoute;
use App\Travel\Routing\Network;
use App\Validation\Weeks;

/**
 * Two campuses in Bogor, as in the example of the specification, with one
 * room each and a schedule without classes.
 *
 * From Cilibende to Baranangsiang it takes 18 minutes by ojol, and 20 in peak
 * hours: 3 on foot, 5 to wait, 5 or 7 for the ride and 5 on foot. The buffer
 * is 5.
 */
final class World
{
    public Zone $cilibende;

    public Zone $baranangsiang;

    public Room $here;

    public Room $there;

    public Schedule $schedule;

    public function __construct()
    {
        $this->cilibende = $this->campus('Cilibende');
        $this->baranangsiang = $this->campus('Baranangsiang');
        $this->here = $this->room($this->cilibende, 'CLB 1.01');
        $this->there = $this->room($this->baranangsiang, 'BRN 2.02');
        $this->schedule = Schedule::factory()->create(['name' => 'Contoh']);

        TravelRoute::factory()->create([
            'from_zone_id' => $this->cilibende->id,
            'to_zone_id' => $this->baranangsiang->id,
            'network' => Network::Ride,
            'steps' => [
                ['by' => 'walk', 'to' => 'Gerbang', 'metres' => 200, 'seconds' => null],
                ['by' => 'ride', 'to' => 'Pintu 2', 'metres' => 1_520, 'seconds' => 274],
                ['by' => 'walk', 'to' => null, 'metres' => 333, 'seconds' => null],
            ],
            'lines' => ['', '', ''],
        ]);
    }

    public function campus(string $name, string $zone = Zone::WHOLE_CAMPUS): Zone
    {
        return Zone::factory()
            ->for(Campus::factory()->create(['name' => "Kampus IPB {$name}"]))
            ->create(['code' => $zone, 'name' => $name]);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function room(Zone $zone, string $code, array $values = []): Room
    {
        $building = Building::factory()->for($zone->campus)->create(['zone_id' => $zone->id, 'name' => "Gedung {$code}"]);

        return Room::factory()->for($building)->create(['code' => $code, ...$values]);
    }

    /**
     * A class of 100 minutes on Monday morning in the room at Cilibende, if
     * nothing else is given.
     *
     * @param  array<string, mixed>  $values  "start" is a time such as "15:00"
     * @param  list<StudentGroup>  $groups
     * @param  list<Lecturer>|array<int, int>  $lecturers  Or the weeks by the id of a lecturer
     */
    public function class(array $values = [], array $groups = [], array $lecturers = []): ClassSession
    {
        if (array_key_exists('start', $values)) {
            $values['start_minute'] = $values['start'] === null ? null : Clock::minutes($values['start']);
            unset($values['start']);
        }

        $class = ClassSession::factory()->for($this->schedule)->create([
            'room_id' => $this->here->id,
            'course_id' => $values['course_id'] ?? Course::factory(),
            ...$values,
        ]);
        $class->groups()->attach(array_map(fn (StudentGroup $group): int => $group->id, $groups));

        foreach ($lecturers as $id => $lecturer) {
            $class->lecturers()->attach($lecturer instanceof Lecturer ? $lecturer->id : $id, ['weeks' => $lecturer instanceof Lecturer ? null : $lecturer]);
        }

        return $class;
    }

    /**
     * Responsi at Cilibende until 15:50, and a lecture at Baranangsiang from
     * 16:00.
     *
     * @return array{ClassSession, ClassSession}
     */
    public function example(StudentGroup $group): array
    {
        return [
            $this->class([
                'course_id' => Course::factory()->create(['code' => 'MK101', 'name' => 'Basis Data'])->id,
                'kind' => 'recitation', 'units' => 1, 'start' => '15:00', 'minutes' => 50, 'size' => 38,
            ], [$group]),
            $this->class([
                'course_id' => Course::factory()->create(['code' => 'MK102', 'name' => 'Statistika'])->id,
                'kind' => 'lecture', 'units' => 2, 'start' => '16:00', 'room_id' => $this->there->id,
                'weeks' => Weeks::ALL,
            ], [$group]),
        ];
    }

    /**
     * Two classes of a new group: until 9:40 in one zone, and then from this
     * time in another one.
     */
    public function move(string $group, Zone $from, Zone $to, string $start): void
    {
        $groups = [$this->group($group)];
        $course = Course::factory()->create(['code' => $group]);
        $this->class(['course_id' => $course->id, 'room_id' => $this->room($from, "A {$group}")->id], $groups);
        $this->class(['room_id' => $this->room($to, "B {$group}")->id, 'start' => $start], $groups);
    }

    /** Without a fake queue, the result is there at once. */
    public function check(): Audit
    {
        return app(StartAudit::class)->handle($this->schedule);
    }

    public function group(string $name = 'TPL A', ?StudentGroup $within = null, int $semester = 3): StudentGroup
    {
        return StudentGroup::factory()->for($this->schedule->term)->create([
            'name' => $name, 'semester' => $semester, 'parent_id' => $within?->id,
        ]);
    }
}
