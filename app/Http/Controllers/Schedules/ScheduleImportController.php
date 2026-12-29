<?php

namespace App\Http\Controllers\Schedules;

use App\Academic\Models\Room;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Gis\Models\Zone;
use App\Http\Controllers\Controller;
use App\Http\Controllers\ReadsUploads;
use App\Models\User;
use App\Scheduling\Enums\Delivery;
use App\Scheduling\Import\ImportSchedule;
use App\Scheduling\Import\ScheduleFile;
use App\Scheduling\Import\ScheduleFileCheck;
use App\Scheduling\Import\ScheduleFileReport;
use App\Scheduling\Import\ScheduleFileRow;
use App\Scheduling\Models\Schedule;
use App\Scheduling\WeekText;
use App\Support\Table\PendingFile;
use App\Support\Table\Table;
use App\Support\Text;
use App\Validation\Weeks;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * A schedule from a file, in two steps: look at what is in it, then save it.
 */
class ScheduleImportController extends Controller
{
    use ReadsUploads;

    /** Nobody reads more rows than this, and the page stays quick. */
    private const int SHOWN = 200;

    public function show(Request $request, ScheduleFileCheck $check): Response
    {
        [$file, $term] = $this->pending($request->user());

        return Inertia::render('schedules/import', [
            'terms' => Term::orderByDesc('starts_on')->get(['id', 'name']),
            'file' => $file === null ? null : $this->result($file, $term, $check->handle($file, $term)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $file = $this->uploaded($request, ScheduleFile::template(), [
            'term_id' => ['required', 'integer', Rule::exists('terms', 'id')],
        ]);
        PendingFile::Schedules->put($request->user(), $file, ['term_id' => $request->integer('term_id')]);

        return to_route('schedules.import.show');
    }

    public function update(Request $request, ImportSchedule $importSchedule): RedirectResponse
    {
        [$file, $term] = $this->pending($request->user());

        if ($file === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => __('import.gone')]);

            return to_route('schedules.import.show');
        }

        $values = $request->validate(['name' => ['required', 'string', 'max:120', $this->isNewName($term)]]);
        $schedule = $importSchedule->handle(
            $file, $term, Text::clean($values['name']), Text::clean($request->input('fingerprint')), $request->user(),
        );
        PendingFile::Schedules->forget($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('schedules.imported', ['name' => $schedule->name])]);

        return to_route('schedules.show', $schedule);
    }

    public function destroy(Request $request): RedirectResponse
    {
        PendingFile::Schedules->forget($request->user());

        return to_route('schedules.import.show');
    }

    public function template(string $format): BinaryFileResponse
    {
        return response()->download(base_path("data/templates/template-jadwal.{$format}"));
    }

    /**
     * The file that this person uploaded, and its semester. Both are null if
     * the semester is gone by now.
     *
     * @return array{Table, Term}|array{null, null}
     */
    private function pending(User $person): array
    {
        $file = PendingFile::Schedules->get($person);
        $term = $file === null ? null : Term::find($file->about['term_id'] ?? null);

        return $file === null || $term === null ? [null, null] : [$file, $term];
    }

    private function isNewName(Term $term): Closure
    {
        return function (string $attribute, mixed $name, Closure $fail) use ($term): void {
            if (Schedule::where('term_id', $term->id)->whereRaw('lower(name) = lower(?)', [Text::clean($name)])->exists()) {
                $fail(__('schedules.name_taken'));
            }
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function result(Table $file, Term $term, ScheduleFileReport $report): array
    {
        $refused = $report->refused();

        return [
            'name' => $file->name,
            'suggestion' => Str::limit(Text::clean(pathinfo($file->name, PATHINFO_FILENAME)), 120, ''),
            'term' => $term->name,
            'term_id' => $term->id,
            'unused' => $file->unused,
            'fingerprint' => $report->fingerprint(),
            'wrong' => count($refused),
            'errors' => collect($refused)->flatMap(fn (ScheduleFileRow $row): array => array_map(
                fn (string $column, string $message): array => [
                    'line' => $row->number,
                    'code' => $row->code,
                    'column' => $column,
                    'message' => $message,
                ],
                array_keys($row->errors),
                $row->errors,
            ))->take(self::SHOWN),
            'count' => count($report->rows) - count($refused),
            'unchecked' => $report->unchecked(),
            'new' => [...$report->names->added(), 'facilities' => $report->newFacilities],
            'notes' => collect($report->notes)->flatMap(fn (array $texts, int $line): array => array_map(
                fn (string $text): array => ['line' => $line, 'text' => $text],
                $texts,
            ))->take(self::SHOWN),
            'classes' => $refused === [] ? $this->classes(array_slice($report->rows, 0, self::SHOWN)) : [],
        ];
    }

    /**
     * @param  list<ScheduleFileRow>  $rows
     * @return list<array<string, mixed>>
     */
    private function classes(array $rows): array
    {
        $rooms = Room::with(['building:id,campus_id,zone_id', 'building.campus:id,name', 'building.zone:id,campus_id,code'])
            ->findMany(array_filter(array_map(fn (ScheduleFileRow $row): ?int => $row->class?->roomId, $rows)))->keyBy('id');
        $zones = Zone::with('campus:id,name')
            ->findMany(array_filter(array_map(fn (ScheduleFileRow $row): ?int => $row->class?->zoneId, $rows)))->keyBy('id');

        $classes = [];
        foreach ($rows as $row) {
            if ($row->class === null) {
                continue;
            }

            $room = $rooms[$row->class->roomId] ?? null;
            $classes[] = [
                'line' => $row->number,
                'code' => $row->class->course->code,
                'course' => $row->class->course->name,
                'kind' => $row->class->kind,
                'groups' => array_map(fn (StudentGroup $group): array => [$group->name, $group->semester], $row->class->groups),
                'size' => $row->class->size,
                'day' => $row->class->day,
                'start' => $row->class->start,
                'minutes' => $row->class->minutes,
                'weeks' => $row->class->weeks === Weeks::ALL ? null : WeekText::write($row->class->weeks),
                'online' => $row->class->delivery === Delivery::Online,
                'room' => $room?->code,
                'place' => $room?->building->place() ?? ($zones[$row->class->zoneId] ?? null)?->label(),
            ];
        }

        return $classes;
    }
}
