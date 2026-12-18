<?php

namespace App\ChangeLog;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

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
        DB::transaction(function () use ($subject, $change, $details): void {
            $before = self::state($subject);

            $change();

            $after = self::state($subject);
            $changes = self::differences($before['values'] ?? [], $after['values'] ?? []);

            if ($changes === []) {
                return;
            }

            $event = match (true) {
                $before === null => 'created',
                $after === null => 'deleted',
                default => 'updated',
            };

            activity()
                ->performedOn($subject)
                ->event($event)
                ->withChanges($changes)
                ->withProperties(array_filter(
                    ['name' => $after['name'] ?? $before['name'] ?? null, ...$details],
                    fn (mixed $value): bool => $value !== null,
                ))
                ->log($event);
        });
    }

    /**
     * @return array{name: ?string, values: array<string, mixed>}|null Null while it doesn't exist
     */
    private static function state(Model&Recorded $subject): ?array
    {
        return $subject->exists
            ? ['name' => $subject->recordedName(), 'values' => $subject->recordedValues()]
            : null;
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
