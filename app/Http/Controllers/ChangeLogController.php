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
        // Classes also have the numbers of their lecturers.
        $lecturers = new Collection($entries->pluck('attribute_changes.*.lecturers')->flatten(2)->pluck(0))
            ->merge($subjects->get('lecturer'))
            ->filter()
            ->unique();

        return [
            'user' => User::whereKey($entries->pluck('causer_id')->merge($subjects->get('user'))->filter()->unique())->pluck('name', 'id'),
            'lecturer' => $lecturers->isEmpty() ? $lecturers : Lecturer::whereKey($lecturers)->pluck('name', 'id'),
        ];
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  Collection<int, string>  $lecturers  Names by id
     * @return array<string, mixed> With names instead of the numbers of lecturers, or null for those who are gone
     */
    private function withNames(array $values, Collection $lecturers): array
    {
        if (isset($values['lecturers'])) {
            $values['lecturers'] = array_map(fn (array $lecturer): array => [$lecturers->get($lecturer[0]), $lecturer[1]], $values['lecturers']);
        }

        return $values;
    }

    /**
     * @param  array{user: Collection<int, string>, lecturer: Collection<int, string>}  $names
     * @return array<string, mixed>
     */
    private function entry(Activity $entry, array $names): array
    {
        $old = $this->withNames($entry->attribute_changes['old'] ?? [], $names['lecturer']);
        $new = $this->withNames($entry->attribute_changes['attributes'] ?? [], $names['lecturer']);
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
            // The one that a class is in.
            'schedule' => $entry->properties['schedule'] ?? null,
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
