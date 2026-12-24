<?php

namespace App\Scheduling;

use App\Academic\Calendar;
use App\Academic\Enums\RoomStatus;
use App\Academic\Models\Facility;
use App\Academic\Models\LecturerTime;
use App\Academic\Models\Room;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Scheduling\Enums\Delivery;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Scheduling\Models\ScheduleRules;
use App\Support\Clock;
use App\Travel\Enums\Mode;
use App\Travel\LoadTravelMatrix;
use App\Travel\Models\TravelSettings;
use App\Travel\TravelMatrix;
use App\Validation\Block;
use App\Validation\Facts;
use App\Validation\RoomFacts;
use App\Validation\Session;
use App\Validation\Weeks;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reads a schedule from the database, and only the facts that matter to it.
 */
class LoadFacts
{
    public function __construct(private LoadTravelMatrix $loadTravel) {}

    public function handle(Schedule $schedule): AuditInput
    {
        $rules = ScheduleRules::current();
        $peakHours = TravelSettings::current()->peakHours();
        $travel = $this->loadTravel->handle();

        $classes = $schedule->classes()
            ->with([
                'course:id,code,name', 'room', 'room.facilities:id,name', 'room.blocks', 'room.building:id,campus_id,zone_id',
                'room.building.campus:id,name,region', 'room.building.zone:id,campus_id,code',
                'zone:id,campus_id,code', 'zone.campus:id,name,region',
            ])
            ->orderBy('id')
            ->get()
            ->keyBy('id');
        $groupsOf = $this->links($schedule, 'class_session_group', 'student_group_id');
        $lecturersOf = $this->links($schedule, 'class_session_lecturer', 'lecturer_id');
        $facilitiesOf = $this->links($schedule, 'class_session_facility', 'facility_id');

        $rooms = $classes->pluck('room')->filter()->keyBy('id');
        $zones = $classes->pluck('zone')->merge($rooms->pluck('building.zone'))->filter()->keyBy('id')->sortKeys();
        $campuses = $classes->pluck('zone.campus')->merge($rooms->pluck('building.campus'))->filter()->keyBy('id')->sortKeys();
        $groups = $this->groups($schedule->term_id, $this->ids($groupsOf));
        $campusOfZone = $zones->map(fn (Zone $zone): int => $zone->campus_id)->all();

        $facts = new Facts(
            days: $rules->days,
            opens: Clock::minutes($rules->opens),
            closes: Clock::minutes($rules->closes),
            breaks: $this->breaks($rules),
            longestWalk: $rules->longest_walk,
            regions: $campuses->map(fn (Campus $campus): string => $campus->region->value)->all(),
            zones: $campusOfZone,
            rooms: $this->rooms($rooms->sortKeys(), $schedule->term),
            groups: $groups->map(fn (StudentGroup $group): ?int => $group->parent_id)->all(),
            lecturers: $this->lecturers($schedule->term_id, $this->ids($lecturersOf)),
            peakDays: $peakHours->days,
            peakPeriods: array_map(
                fn (array $period): array => [Clock::minutes($period['from']), Clock::minutes($period['until'])],
                $peakHours->periods,
            ),
            trips: $this->trips($travel, array_keys($campusOfZone), peak: false),
            peakTrips: $this->trips($travel, array_keys($campusOfZone), peak: true),
        );

        $sessions = $classes->map(fn (ClassSession $class): Session => new Session(
            id: $class->id,
            day: $class->day,
            start: $class->start_minute ?? 0,
            minutes: $class->minutes,
            weeks: $class->weeks,
            room: $class->room_id,
            zone: $class->zone_id,
            online: $class->delivery === Delivery::Online,
            size: $class->size,
            types: $class->room_types,
            facilities: array_keys($facilitiesOf[$class->id] ?? []),
            groups: array_keys($groupsOf[$class->id] ?? []),
            lecturers: $lecturersOf[$class->id] ?? [],
        ));

        return new AuditInput(
            facts: $facts,
            sessions: array_values($sessions->all()),
            classes: $classes,
            groups: $groups,
            facilities: Facility::whereKey($this->ids($facilitiesOf))->orderBy('name')->pluck('name', 'id')->all(),
            rules: $rules,
            travel: $travel,
        );
    }

    /**
     * What each class is linked with, always in the same order, so that the
     * version only changes with the content. There are thousands of links, and
     * a model for each of them would take ten times as long.
     *
     * @return array<int, array<int, int>> Class, id, weeks
     */
    private function links(Schedule $schedule, string $table, string $column): array
    {
        $links = [];
        foreach (DB::table($table)->whereIn('class_session_id', $schedule->classes()->select('id'))->orderBy($column)->get() as $link) {
            $links[$link->class_session_id][$link->{$column}] = $link->weeks ?? Weeks::ALL;
        }

        return $links;
    }

    /**
     * Everything that at least one class is linked with.
     *
     * @param  array<int, array<int, int>>  $links
     * @return list<int>
     */
    private function ids(array $links): array
    {
        $ids = array_keys(array_replace([], ...array_values($links)));
        sort($ids);

        return $ids;
    }

    /** @return list<Block> */
    private function breaks(ScheduleRules $rules): array
    {
        $blocks = [];
        foreach ($rules->breaks as $break) {
            foreach ($break['active'] ? $break['days'] : [] as $day) {
                $blocks[] = new Block($day, Clock::minutes($break['from']), Clock::minutes($break['until']));
            }
        }

        return $blocks;
    }

    /**
     * @param  Collection<int, Room>  $rooms
     * @return array<int, RoomFacts>
     */
    private function rooms(Collection $rooms, Term $term): array
    {
        $calendar = Calendar::for($term);

        return $rooms->map(fn (Room $room): RoomFacts => new RoomFacts(
            campus: $room->building->campus_id,
            zone: $room->building->zone_id,
            seats: $room->capacity,
            type: $room->type->value,
            facilities: array_values($room->facilities->pluck('id')->sort()->all()),
            closed: $room->status !== RoomStatus::Active,
            blocked: $this->blocked($room, $calendar, $term),
        ))->all();
    }

    /**
     * Rooms are blocked by date. This gives the weeks and the times of the
     * classes that would have met then.
     *
     * @return list<Block>
     */
    private function blocked(Room $room, Calendar $calendar, Term $term): array
    {
        $weeks = [];
        foreach ($room->blocks as $block) {
            $day = Carbon::instance($block->starts_at)->max($term->starts_on)->startOfDay();

            for (; $day < $block->ends_at && $day < $term->finals_from; $day = $day->addDay()) {
                $classes = $calendar->classesOn($day);

                if ($classes !== null) {
                    $from = max(0, (int) $day->diffInMinutes($block->starts_at));
                    $until = min(1440, (int) ceil($day->diffInMinutes($block->ends_at)));
                    $weeks["{$classes['weekday']} {$from} {$until}"] = ($weeks["{$classes['weekday']} {$from} {$until}"] ?? 0) | 1 << $classes['week'];
                }
            }
        }

        $blocks = [];
        foreach ($weeks as $time => $when) {
            [$day, $from, $until] = array_map(intval(...), explode(' ', $time));
            $blocks[] = new Block($day, $from, $until, $when);
        }

        return $blocks;
    }

    /**
     * These groups, and all others in the same tree: who is in a class of
     * "TPL A" depends on its practical groups.
     *
     * @param  array<int, int>  $used
     * @return Collection<int, StudentGroup>
     */
    private function groups(int $term, array $used): Collection
    {
        $all = StudentGroup::where('term_id', $term)->orderBy('id')->get(['id', 'parent_id', 'semester', 'name'])->keyBy('id');

        $top = function (StudentGroup $group) use ($all): int {
            while ($group->parent_id !== null) {
                $group = $all[$group->parent_id];
            }

            return $group->id;
        };
        $trees = $all->only($used)->map($top)->unique();

        return $all->filter(fn (StudentGroup $group): bool => $trees->contains($top($group)));
    }

    /**
     * @param  array<int, int>  $lecturers
     * @return array<int, list<Block>>
     */
    private function lecturers(int $term, array $lecturers): array
    {
        $blocks = array_fill_keys($lecturers, []);
        foreach (LecturerTime::where('term_id', $term)->whereIn('lecturer_id', $lecturers)->orderBy('id')->get() as $time) {
            $blocks[$time->lecturer_id][] = new Block($time->day, Clock::minutes($time->from), Clock::minutes($time->until));
        }

        return $blocks;
    }

    /**
     * @param  list<int>  $zones
     * @return array<int, array<int, array{int, int, bool}>>
     */
    private function trips(TravelMatrix $travel, array $zones, bool $peak): array
    {
        $trips = [];
        foreach ($zones as $from) {
            foreach ($zones as $to) {
                $gap = $travel->gap($from, $to, $peak);

                if ($gap !== null) {
                    $trips[$from][$to] = [$gap->trip->minutes(), $gap->buffer, $gap->trip->mode === Mode::Walk];
                }
            }
        }

        return $trips;
    }
}
