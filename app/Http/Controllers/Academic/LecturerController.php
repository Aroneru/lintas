<?php

namespace App\Http\Controllers\Academic;

use App\Academic\Models\Lecturer;
use App\Academic\Models\LecturerTime;
use App\Academic\Models\Term;
use App\Academic\NameLock;
use App\ChangeLog\ChangeLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\LecturerRequest;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\UsedByClasses;
use App\Support\Text;
use App\Support\Version;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lecturers, and when they can't teach. Only people who make schedules see
 * that.
 */
class LecturerController extends Controller
{
    use ChoosesTerm;

    public function index(Request $request): Response|RedirectResponse
    {
        [$terms, $term] = $this->terms($request);
        $search = Text::clean($request->query('search'));

        $lecturers = Lecturer::query()
            ->when($search !== '', fn (Builder $query) => $query->whereAny(['name', 'code'], 'ilike', Text::containing($search)))
            ->orderBy('name')
            ->orderBy('code')
            ->orderBy('id')
            ->with(['times' => fn (HasMany $query) => $query->where('term_id', $term?->id)])
            ->paginate(50)
            ->withQueryString()
            ->through(fn (Lecturer $lecturer): array => [...$lecturer->only(['id', 'name', 'code']), 'times' => $this->times($lecturer, $term)]);

        // The last lecturer of the last page was just deleted.
        if ($lecturers->isEmpty() && $lecturers->currentPage() > 1) {
            return redirect($lecturers->url($lecturers->lastPage()));
        }

        return Inertia::render('lecturers/index', [
            'lecturers' => $lecturers,
            'terms' => $terms->map->only(['id', 'name']),
            'filters' => ['search' => $search, 'term' => $term?->id],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request);
    }

    public function store(LecturerRequest $request): RedirectResponse
    {
        return $this->save($request, new Lecturer, 'lecturers.created');
    }

    public function edit(Request $request, Lecturer $lecturer): Response
    {
        return $this->form($request, $lecturer);
    }

    public function update(LecturerRequest $request, Lecturer $lecturer): RedirectResponse
    {
        return $this->save($request, $lecturer, 'lecturers.updated');
    }

    public function destroy(Lecturer $lecturer): RedirectResponse
    {
        UsedByClasses::check(
            fn () => ChangeLog::record($lecturer, fn () => $lecturer->delete()),
            ClassSession::whereHas('lecturers', fn (Builder $query) => $query->whereKey($lecturer->id)),
            'lecturer',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('lecturers.removed', ['name' => $lecturer->name])]);

        return to_route('lecturers.index');
    }

    private function save(LecturerRequest $request, Lecturer $lecturer, string $done): RedirectResponse
    {
        $term = $request->integer('term_id') ?: null;

        ChangeLog::record($lecturer, function () use ($request, $lecturer, $term): void {
            if ($lecturer->exists) {
                Version::check($lecturer, $request->date('version'));
            }

            NameLock::take();
            // Also if only the times are different, so nobody overwrites them.
            $lecturer->fill($request->lecturer())->touch();

            if ($term !== null) {
                $lecturer->times()->where('term_id', $term)->delete();
                $lecturer->times()->createMany(array_map(fn (array $time): array => [...$time, 'term_id' => $term], $request->times()));
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __($done, ['name' => $lecturer->name])]);

        return to_route('lecturers.index', array_filter(['term' => $term]));
    }

    private function form(Request $request, ?Lecturer $lecturer = null): Response
    {
        [, $term] = $this->terms($request);

        return Inertia::render('lecturers/form', [
            'lecturer' => $lecturer === null ? null : [
                ...$lecturer->only(['id', 'name', 'code']),
                'times' => $this->times($lecturer, $term),
                'version' => $lecturer->updated_at->toDateTimeString(),
            ],
            // The one that the times are for.
            'term' => $term?->only(['id', 'name']),
        ]);
    }

    /** @return list<array{day: int, from: string, until: string}> */
    private function times(Lecturer $lecturer, ?Term $term): array
    {
        return array_values($lecturer->times
            ->where('term_id', $term?->id)
            ->map(fn (LecturerTime $time): array => ['day' => $time->day, 'from' => $time->from, 'until' => $time->until])
            ->all());
    }
}
