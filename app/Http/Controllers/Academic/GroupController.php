<?php

namespace App\Http\Controllers\Academic;

use App\Academic\Actions\SaveGroups;
use App\Academic\GroupNames;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Academic\NameLock;
use App\ChangeLog\ChangeLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\GroupRequest;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\UsedByClasses;
use App\Support\Text;
use App\Support\Version;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Groups of students who have classes together.
 */
class GroupController extends Controller
{
    use ChoosesTerm;

    public function index(Request $request): Response|RedirectResponse
    {
        [$terms, $term] = $this->terms($request);
        $search = Text::clean($request->query('search'));

        $groups = StudentGroup::query()
            ->where('term_id', $term?->id)
            ->when($search !== '', fn (Builder $query) => $query->where('name', 'ilike', Text::containing($search)))
            ->orderBy('semester')
            ->orderBy('name')
            ->with('parent:id,name')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (StudentGroup $group): array => [...$group->only(['id', 'name', 'semester']), 'parent' => $group->parent?->name]);

        // The last group of the last page was just deleted.
        if ($groups->isEmpty() && $groups->currentPage() > 1) {
            return redirect($groups->url($groups->lastPage()));
        }

        return Inertia::render('groups/index', [
            'groups' => $groups,
            'terms' => $terms->map->only(['id', 'name']),
            'filters' => ['search' => $search, 'term' => $term?->id],
        ]);
    }

    public function create(Request $request): Response|RedirectResponse
    {
        [, $term] = $this->terms($request);

        return $term === null ? to_route('groups.index') : $this->form($term);
    }

    public function store(GroupRequest $request, SaveGroups $saveGroups): RedirectResponse
    {
        return $this->save($request, new StudentGroup($request->safe(['term_id'])), $saveGroups, 'groups.created');
    }

    public function edit(StudentGroup $group): Response
    {
        return $this->form($group->term, $group);
    }

    public function update(GroupRequest $request, StudentGroup $group, SaveGroups $saveGroups): RedirectResponse
    {
        return $this->save($request, $group, $saveGroups, 'groups.updated');
    }

    public function destroy(StudentGroup $group): RedirectResponse
    {
        UsedByClasses::check(
            // The groups that belong to it stay, on their own.
            fn () => ChangeLog::recordAll([$group, ...$group->children], fn () => $group->delete()),
            ClassSession::whereHas('groups', fn (Builder $query) => $query->whereKey($group->id)),
            'group',
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => __('groups.deleted', ['name' => $group->label()])]);

        return to_route('groups.index', ['term' => $group->term_id]);
    }

    private function save(GroupRequest $request, StudentGroup $group, SaveGroups $saveGroups, string $done): RedirectResponse
    {
        ChangeLog::record($group, function () use ($request, $group, $saveGroups): void {
            if ($group->exists) {
                Version::check($group, $request->date('version'));
            }

            NameLock::take();
            $saveGroups->handle($group->term, [$group->fill($request->safe(['name', 'semester']))]);

            if ($request->input('parent') !== GroupRequest::BY_NAME) {
                $this->move($group, $request->integer('parent') ?: null);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __($done, ['name' => $group->label()])]);

        return to_route('groups.index', ['term' => $group->term_id]);
    }

    /**
     * Puts a group where its name doesn't say. In a circle of groups, nobody
     * could find out anymore who belongs to whom.
     */
    private function move(StudentGroup $group, ?int $parent): void
    {
        $groups = GroupNames::known($group->term);
        $into = array_find($groups->all(), fn (StudentGroup $other): bool => $other->id === $parent);

        if ($into !== null && $groups->isWithin($into, $group)) {
            throw ValidationException::withMessages(['parent' => __('groups.circle', ['name' => $into->label()])]);
        }

        $group->update(['parent_id' => $into?->id]);
    }

    private function form(Term $term, ?StudentGroup $group = null): Response
    {
        $groups = GroupNames::known($term);

        return Inertia::render('groups/form', [
            'group' => $group === null ? null : [
                ...$group->only(['id', 'name', 'semester']),
                'parent' => $group->parent_id === $groups->parent($group)?->id ? GroupRequest::BY_NAME : $group->parent_id ?? '',
                'version' => $group->updated_at->toDateTimeString(),
            ],
            'term' => $term->only(['id', 'name']),
            'parents' => array_values(array_map(
                fn (StudentGroup $other): array => ['id' => $other->id, 'name' => $other->label()],
                array_filter($groups->all(), fn (StudentGroup $other): bool => $group === null || ! $groups->isWithin($other, $group)),
            )),
        ]);
    }
}
