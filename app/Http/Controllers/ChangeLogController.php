<?php

namespace App\Http\Controllers;

use App\Academic\Models\Lecturer;
use App\ChangeLog\Recorded;
use App\Models\User;
use App\Support\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Activitylog\Models\Activity;

class ChangeLogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $kinds = $this->kinds();
        $kind = Text::clean($request->query('kind'));
        $kind = in_array($kind, $kinds, true) ? $kind : '';
        $person = $request->integer('person');

        $entries = Activity::query()
            ->when($kind !== '', fn (Builder $query) => $query->where('subject_type', $kind))
            ->when($person > 0, fn (Builder $query) => $query->where('causer_type', 'user')->where('causer_id', $person))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();
        $names = $this->names($entries->getCollection());

        return Inertia::render('change-log/index', [
            'entries' => $entries->through(fn (Activity $entry): array => $this->entry($entry, $names)),
            'filters' => ['kind' => $kind, 'person' => $person ?: ''],
            'kinds' => $kinds,
            'people' => User::query()
                ->whereIn('id', Activity::where('causer_type', 'user')->select('causer_id'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map->only(['id', 'name']),
        ]);
    }

    /**
     * Everything whose changes are kept.
     *
     * @return list<string>
     */
    private function kinds(): array
    {
        return array_keys(Arr::where(Relation::morphMap(), fn (string $class): bool => is_subclass_of($class, Recorded::class)));
    }

    /**
     * The log itself has no names of people. They come from the accounts and
     * the list of lecturers, so they disappear from here when they are deleted
     * there.
     *
     * @param  Collection<int, Activity>  $entries
     * @return array{user: Collection<int, string>, lecturer: Collection<int, string>} By id
     */
    private function names(Collection $entries): array
    {
        $subjects = $entries->groupBy('subject_type')->map->pluck('subject_id');
        $lecturers = $subjects->get('lecturer');

        return [
            'user' => User::whereKey($entries->pluck('causer_id')->merge($subjects->get('user'))->filter()->unique())->pluck('name', 'id'),
            'lecturer' => $lecturers === null ? new Collection : Lecturer::whereKey($lecturers->unique())->pluck('name', 'id'),
        ];
    }

    /**
     * @param  array{user: Collection<int, string>, lecturer: Collection<int, string>}  $names
     * @return array<string, mixed>
     */
    private function entry(Activity $entry, array $names): array
    {
        $old = $entry->attribute_changes['old'] ?? [];
        $new = $entry->attribute_changes['attributes'] ?? [];
        $changes = $old + $new;

        // The page only says that an outline changed. And the number of a
        // building only helps when its name doesn't show the difference.
        unset($changes['shape']);
        if (isset($changes['building'])) {
            unset($changes['building_id']);
        }

        return [
            'id' => $entry->id,
            'at' => $entry->created_at?->toIso8601String(),
            'kind' => $entry->subject_type,
            'name' => isset($names[$entry->subject_type])
                ? $names[$entry->subject_type]->get($entry->subject_id)
                : $entry->properties['name'] ?? null,
            // How people travel, for times between zones.
            'mode' => $entry->properties['mode'] ?? null,
            'event' => $entry->event,
            'source' => $entry->properties['source'] ?? null,
            'by' => $entry->causer_id === null ? null : ['name' => $names['user']->get($entry->causer_id)],
            'redrawn' => isset($old['shape'], $new['shape']),
            'changes' => array_map(fn (string $field): array => [
                'field' => $field,
                'old' => $old[$field] ?? null,
                'new' => $new[$field] ?? null,
            ], array_keys($changes)),
        ];
    }
}
