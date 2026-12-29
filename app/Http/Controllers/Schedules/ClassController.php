<?php

namespace App\Http\Controllers\Schedules;

use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\GroupNames;
use App\Academic\LecturerNames;
use App\Academic\Models\Course;
use App\Academic\Models\Facility;
use App\Academic\Models\Lecturer;
use App\Academic\Models\Room;
use App\Academic\Models\StudentGroup;
use App\Academic\NameLock;
use App\ChangeLog\ChangeLog;
use App\Gis\Models\Zone;
use App\Http\Controllers\Controller;
use App\Http\Requests\Schedules\ClassRequest;
use App\Scheduling\Actions\SaveClasses;
use App\Scheduling\Actions\StartAudit;
use App\Scheduling\AuditData;
use App\Scheduling\ClassList;
use App\Scheduling\Enums\ClassKind;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use App\Scheduling\Models\ScheduleRules;
use App\Scheduling\ScheduleData;
use App\Support\Clock;
use App\Support\Text;
use App\Support\Version;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The classes of a schedule. After every change it is checked again.
 */
class ClassController extends Controller
{
    public function index(Request $request, Schedule $schedule, ScheduleData $schedules, AuditData $audits, ClassList $list): Response|RedirectResponse
    {
        $search = Text::clean($request->query('search'));
        $without = Text::clean($request->query('without'));
        $without = in_array($without, ClassList::NEEDED, true) ? $without : '';
        $classes = $list->page($schedule, $search, $without);

        // The last class of the last page was just deleted.
        if ($classes->isEmpty() && $classes->currentPage() > 1) {
            return redirect($classes->url($classes->lastPage()));
        }

        return Inertia::render('classes/index', [
            'schedule' => $schedules->about($schedule),
            'audit' => $audits->state($schedule->latestAudit),
            'result' => $audits->result($schedule),
            'classes' => $classes,
            'filters' => ['search' => $search, 'without' => $without],
        ]);
    }

    public function create(Schedule $schedule): Response
    {
        return $this->form($schedule);
    }

    public function store(ClassRequest $request, Schedule $schedule, SaveClasses $saveClasses): RedirectResponse
    {
        return $this->save($request, $schedule, new ClassSession, $saveClasses, 'classes.created');
    }

    public function edit(Schedule $schedule, ClassSession $class): Response
    {
        return $this->form($schedule, $class);
    }

    public function update(ClassRequest $request, Schedule $schedule, ClassSession $class, SaveClasses $saveClasses): RedirectResponse
    {
        return $this->save($request, $schedule, $class, $saveClasses, 'classes.updated');
    }

    public function destroy(Request $request, Schedule $schedule, ClassSession $class, StartAudit $startAudit): RedirectResponse
    {
        ChangeLog::record($class, fn () => $class->delete(), ['schedule' => $schedule->name]);
        $startAudit->handle($schedule, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('classes.deleted', ['name' => $class->recordedName()])]);

        return to_route('schedules.classes.index', $schedule);
    }

    private function save(ClassRequest $request, Schedule $schedule, ClassSession $class, SaveClasses $saveClasses, string $done): RedirectResponse
    {
        ChangeLog::record($class, function () use ($request, $schedule, $class, $saveClasses): void {
            if ($class->exists) {
                Version::check($class, $request->date('version'));
            }

            NameLock::take();
            $saveClasses->handle($schedule, [[$request->class(), $class]], $request->user());
        }, ['schedule' => $schedule->name]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __($done, ['name' => $class->recordedName()])]);

        // With the problems that this class has now.
        return to_route('schedules.show', ['schedule' => $schedule, 'class' => $class->id]);
    }

    private function form(Schedule $schedule, ?ClassSession $class = null): Response
    {
        $rules = ScheduleRules::current();
        $groups = GroupNames::known($schedule->term);
        $lecturers = LecturerNames::known();

        return Inertia::render('classes/form', [
            'schedule' => $schedule->only(['id', 'name']),
            'class' => $class === null ? null : $this->values($class, $rules, $lecturers),
            'options' => [
                'courses' => Course::orderBy('code')->get(['code', 'name'])->map->only(['code', 'name']),
                'groups' => array_map(fn (StudentGroup $group): string => $group->label(), $groups->all()),
                'lecturers' => array_map($lecturers->label(...), $lecturers->all()),
                'rooms' => $this->rooms(),
                'zones' => $this->zones(),
                'room_types' => RoomType::cases(),
                'facilities' => Facility::orderBy('name')->pluck('name'),
                'minutes' => array_combine(
                    array_column(ClassKind::cases(), 'value'),
                    array_map(fn (ClassKind $kind): int => $rules->minutes($kind, 1), ClassKind::cases()),
                ),
            ],
        ]);
    }

    /**
     * What the form shows, with the names under which it sends it back.
     *
     * @return array<string, mixed>
     */
    private function values(ClassSession $class, ScheduleRules $rules, LecturerNames $lecturers): array
    {
        $usual = $class->units === null ? null : $rules->minutes($class->kind, $class->units);
        $weeks = array_column($class->lecturerWeeks(), 1, 0);

        return [
            'id' => $class->id,
            'code' => $class->course->code,
            'course' => $class->course->name,
            ...$class->only(['kind', 'units', 'size', 'day', 'delivery', 'zone_id', 'room_types']),
            // Empty means the usual length, also after it changed.
            'minutes' => $class->minutes === $usual ? null : $class->minutes,
            'start' => $class->start_minute === null ? null : Clock::time($class->start_minute),
            'weeks' => $class->weeksInWords() ?? '',
            'groups' => $class->groups->map(fn (StudentGroup $group): string => $group->label())->all(),
            'lecturers' => $class->lecturers->map(fn (Lecturer $lecturer): array => [
                'name' => $lecturers->label($lecturer), 'weeks' => $weeks[$lecturer->id] ?? '',
            ])->all(),
            'room' => $class->room?->code,
            'facilities' => $class->facilities->pluck('name'),
            'version' => $class->updated_at->toDateTimeString(),
        ];
    }

    /** @return list<array<string, mixed>> Those that people can use */
    private function rooms(): array
    {
        return array_values(Room::query()
            ->where('status', RoomStatus::Active)
            ->with(['building:id,campus_id,zone_id', 'building.campus:id,name', 'building.zone:id,campus_id,code'])
            ->orderBy('code')
            ->get(['id', 'building_id', 'code', 'type', 'capacity'])
            ->map(fn (Room $room): array => [...$room->only(['code', 'type', 'capacity']), 'place' => $room->building->place()])
            ->all());
    }

    /** @return list<array{id: int, name: string}> */
    private function zones(): array
    {
        return array_values(Zone::with('campus:id,name')
            ->get(['id', 'campus_id', 'code'])
            ->map(fn (Zone $zone): array => ['id' => $zone->id, 'name' => $zone->label()])
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->all());
    }
}
