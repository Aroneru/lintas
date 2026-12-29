<?php

namespace App\Http\Controllers\Academic;

use App\Academic\Models\Holiday;
use App\Academic\Models\Term;
use App\ChangeLog\ChangeLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\TermRequest;
use App\Scheduling\Models\Schedule;
use App\Support\Version;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Semesters, with the dates of IPB's academic calendar.
 */
class TermController extends Controller
{
    public function index(): Response
    {
        $schedules = Schedule::groupBy('term_id')->selectRaw('term_id, count(*) as count')->pluck('count', 'term_id');

        return Inertia::render('terms/index', [
            'terms' => Term::orderByDesc('starts_on')->get()->map(fn (Term $term): array => [
                ...$term->only(['id', 'name']),
                ...$this->dates($term),
                'schedules' => $schedules[$term->id] ?? 0,
            ]),
        ]);
    }

    public function create(): Response
    {
        return $this->form();
    }

    public function store(TermRequest $request): RedirectResponse
    {
        return $this->save($request, new Term, 'terms.created');
    }

    public function edit(Term $term): Response
    {
        return $this->form($term);
    }

    public function update(TermRequest $request, Term $term): RedirectResponse
    {
        return $this->save($request, $term, 'terms.updated');
    }

    /** Groups and the times of lecturers belong to a semester, and go with it. */
    public function destroy(Term $term): RedirectResponse
    {
        $schedules = Schedule::where('term_id', $term->id)->count();
        if ($schedules > 0) {
            throw ValidationException::withMessages(['term' => trans_choice('terms.still_used', $schedules)]);
        }

        ChangeLog::record($term, fn () => $term->delete());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('terms.deleted', ['name' => $term->name])]);

        return to_route('terms.index');
    }

    private function save(TermRequest $request, Term $term, string $done): RedirectResponse
    {
        ChangeLog::record($term, function () use ($request, $term): void {
            if ($term->exists) {
                Version::check($term, $request->date('version'));
            }

            // Also if only a holiday is different, so nobody overwrites it.
            $term->fill($request->safe(['name', ...Term::DATES]))->touch();
            $term->holidays()->delete();
            $term->holidays()->createMany($request->holidays());
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __($done, ['name' => $term->name])]);

        return to_route('terms.index');
    }

    private function form(?Term $term = null): Response
    {
        return Inertia::render('terms/form', [
            'term' => $term === null ? null : [
                ...$term->only(['id', 'name']),
                ...$this->dates($term),
                'holidays' => $term->holidays->map(fn (Holiday $holiday): array => [
                    'date' => $holiday->date->toDateString(),
                    'name' => $holiday->name,
                    'replaced_on' => $holiday->replaced_on?->toDateString() ?? '',
                ]),
                'version' => $term->updated_at->toDateTimeString(),
            ],
        ]);
    }

    /** @return array<string, string> */
    private function dates(Term $term): array
    {
        return array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $term->only(Term::DATES));
    }
}
