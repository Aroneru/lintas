<?php

namespace App\ChangeLog;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Support\ActivityBuffer;
use Spatie\Activitylog\Support\ActivityLogStatus;
use Spatie\Activitylog\Support\CauserResolver;

final class ChangeLog
{
    /**
     * Runs a change and writes one entry with everything that became
     * different. Both happen in one transaction, so there is never a change
     * without an entry, or the other way around.
     *
     * @param  array<string, mixed>  $details  Extra facts, such as where the change came from
     */
    public static function record(Model&Recorded $subject, Closure $change, array $details = []): void
    {
        self::recordAll([$subject], $change, $details);
    }

    /**
     * The same for many subjects of one kind, with an entry for each. It takes
     * about as many queries as for one, so a long file is saved in seconds.
     *
     * @param  list<Model&Recorded>  $subjects
     * @param  array<string, mixed>  $details
     */
    public static function recordAll(array $subjects, Closure $change, array $details = []): void
    {
        DB::transaction(function () use ($subjects, $change, $details): void {
            if (app(ActivityLogStatus::class)->disabled()) {
                $change();

                return;
            }

            $before = self::states($subjects);

            $change();

            $after = self::states($subjects);
            $entries = new ActivityBuffer;

            foreach ($subjects as $index => $subject) {
                $entry = self::entry($subject, $before[$index], $after[$index], $details);

                if ($entry !== null) {
                    $entries->add($entry);
                }
            }

            $entries->flush();
        });
    }

    /**
     * @param  list<Model&Recorded>  $subjects
     * @return list<array{name: ?string, values: array<string, mixed>}|null> Null while it doesn't exist
     */
    private static function states(array $subjects): array
    {
        $existing = array_values(array_filter($subjects, fn (Model $subject): bool => $subject->exists));

        if ($existing !== []) {
            (new Collection($existing))->load($existing[0]->recordedRelations());
        }

        return array_map(fn (Model&Recorded $subject): ?array => $subject->exists
            ? ['name' => $subject->recordedName(), 'values' => $subject->recordedValues()]
            : null, $subjects);
    }

    /**
     * @param  array{name: ?string, values: array<string, mixed>}|null  $before
     * @param  array{name: ?string, values: array<string, mixed>}|null  $after
     * @param  array<string, mixed>  $details
     * @return Activity|null Null if nothing changed
     */
    private static function entry(Model $subject, ?array $before, ?array $after, array $details): ?Activity
    {
        $changes = self::differences($before['values'] ?? [], $after['values'] ?? []);

        if ($changes === []) {
            return null;
        }

        $event = match (true) {
            $before === null => 'created',
            $after === null => 'deleted',
            default => 'updated',
        };

        $entry = new Activity([
            'description' => $event,
            'event' => $event,
            'attribute_changes' => $changes,
            'properties' => array_filter(
                ['name' => $after['name'] ?? $before['name'] ?? null, ...$details],
                fn (mixed $value): bool => $value !== null,
            ),
        ]);
        $entry->subject()->associate($subject);
        $entry->causer()->associate(app(CauserResolver::class)->resolve());

        return $entry;
    }

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @return array{old?: array<string, mixed>, attributes?: array<string, mixed>}
     */
    private static function differences(array $old, array $new): array
    {
        $changed = array_filter(
            array_keys($old + $new),
            fn (string $key): bool => ($old[$key] ?? null) !== ($new[$key] ?? null),
        );

        return array_filter([
            'old' => array_intersect_key($old, array_flip($changed)),
            'attributes' => array_intersect_key($new, array_flip($changed)),
        ]);
    }
}
