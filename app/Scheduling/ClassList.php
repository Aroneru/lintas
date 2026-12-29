<?php

namespace App\Scheduling;

use App\Academic\Models\Lecturer;
use App\Academic\Models\StudentGroup;
use App\Scheduling\Enums\Delivery;
use App\Scheduling\Models\Audit;
use App\Scheduling\Models\AuditViolation;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The classes of a schedule as people see them.
 */
class ClassList
{
    /** What a check needs to find every problem. It counts the classes without it, see RunAudit. */
    public const array NEEDED = ['time', 'room', 'size', 'groups', 'lecturers'];

    /** For row(). */
    private const array RELATIONS = [
        'course', 'groups', 'lecturers', 'room.building.campus', 'room.building.zone', 'zone.campus',
    ];

    /**
     * In the order of the courses.
     *
     * @param  string  $search  Empty for all of them
     * @param  string  $without  One of NEEDED, or empty
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function page(Schedule $schedule, string $search, string $without): LengthAwarePaginator
    {
        $page = ClassSession::query()
            ->where('schedule_id', $schedule->id)
            ->join('courses', 'courses.id', '=', 'course_id')
            ->when($search !== '', fn (Builder $query) => $this->find($query, Text::containing($search)))
            ->tap(fn (Builder $query) => $this->lacking($query, $without))
            ->orderBy('courses.code')
            ->orderBy('kind')
            ->orderBy('class_sessions.id')
            ->select('class_sessions.*')
            ->with(self::RELATIONS)
            ->paginate(50)
            ->withQueryString();
        $problems = $this->problems($schedule->result, $page->pluck('id'));

        return $page->through(fn (ClassSession $class): array => $this->row($class, $problems));
    }

    /**
     * One class, or null if this schedule doesn't have it.
     *
     * @return array<string, mixed>|null
     */
    public function one(Schedule $schedule, int $id): ?array
    {
        $class = $schedule->classes()->with(self::RELATIONS)->find($id);

        return $class === null ? null : $this->row($class, $this->problems($schedule->result, new Collection([$id])));
    }

    /**
     * @param  Collection<int, int>|null  $problems
     * @return array<string, mixed>
     */
    private function row(ClassSession $class, ?Collection $problems): array
    {
        $weeks = array_column($class->lecturerWeeks(), 1, 0);

        return [
            'id' => $class->id,
            'code' => $class->course->code,
            'course' => $class->course->name,
            'kind' => $class->kind,
            'groups' => $class->groups->map(fn (StudentGroup $group): array => [$group->name, $group->semester])->all(),
            'size' => $class->size,
            'lecturers' => $class->lecturers->map(fn (Lecturer $lecturer): array => ['name' => $lecturer->name, 'weeks' => $weeks[$lecturer->id]])->all(),
            'day' => $class->day,
            'start' => $class->start_minute,
            'minutes' => $class->minutes,
            'weeks' => $class->weeksInWords(),
            'online' => $class->delivery === Delivery::Online,
            'room' => $class->room?->code,
            'place' => $class->place(),
            'problems' => $problems === null ? null : $problems[$class->id] ?? 0,
        ];
    }

    /**
     * How many problems these classes have in the latest result.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<int, int>|null By the id of the class. Null if there is no result yet
     */
    private function problems(?Audit $result, Collection $ids): ?Collection
    {
        if ($result === null) {
            return null;
        }

        $of = fn (string $class) => AuditViolation::query()->toBase()
            ->where('audit_id', $result->id)
            ->whereIn($class, $ids)
            ->select("{$class} as class");

        return DB::query()
            ->fromSub($of('first_class_id')->unionAll($of('second_class_id')), 'problems')
            ->groupBy('class')
            ->selectRaw('class, count(*) as count')
            ->pluck('count', 'class');
    }

    /**
     * Those with this text in the course, a group, a lecturer, the room or the
     * place.
     *
     * @param  Builder<ClassSession>  $classes
     */
    private function find(Builder $classes, string $text): void
    {
        $classes
            ->leftJoin('rooms', 'rooms.id', '=', 'room_id')
            ->leftJoin('buildings', 'buildings.id', '=', 'building_id')
            ->leftJoin('zones', 'zones.id', '=', DB::raw('coalesce(class_sessions.zone_id, buildings.zone_id)'))
            ->leftJoin('campuses', 'campuses.id', '=', DB::raw('coalesce(buildings.campus_id, zones.campus_id)'))
            ->where(fn (Builder $query) => $query
                ->whereAny(['courses.code', 'courses.name', 'rooms.code'], 'ilike', $text)
                ->orWhereRaw("concat_ws(' ', campuses.name, zones.code) ilike ?", [$text])
                ->orWhereHas('groups', fn (Builder $query) => $query->where('student_groups.name', 'ilike', $text))
                ->orWhereHas('lecturers', fn (Builder $query) => $query->whereAny(['lecturers.name', 'lecturers.code'], 'ilike', $text)));
    }

    /**
     * @param  Builder<ClassSession>  $classes
     */
    private function lacking(Builder $classes, string $needed): void
    {
        match ($needed) {
            'time' => $classes->whereNull('day'),
            'room' => $classes->whereNull('room_id')->where('delivery', Delivery::OnSite),
            // Nobody needs its size without a room.
            'size' => $classes->whereNull('size')->whereNotNull('room_id'),
            'groups', 'lecturers' => $classes->whereDoesntHave($needed),
            default => null,
        };
    }
}
