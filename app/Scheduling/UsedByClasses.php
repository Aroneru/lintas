<?php

namespace App\Scheduling;

use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\Schedule;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Rooms, zones, courses, groups and lecturers stay as long as a class needs
 * them. The database refuses to delete them (docs/decisions/0012), and this
 * says where people have to look.
 */
final class UsedByClasses
{
    /** What PostgreSQL answers when something else still points to a row. */
    private const array REFUSED = ['23001', '23503'];

    /**
     * @param  Closure(): void  $delete
     * @param  Builder<ClassSession>  $classes  Those that need it
     * @param  string  $field  Where the form shows the message
     *
     * @throws ValidationException
     */
    public static function check(Closure $delete, Builder $classes, string $field): void
    {
        try {
            $delete();
        } catch (QueryException $refused) {
            if (! in_array($refused->getCode(), self::REFUSED, true)) {
                throw $refused;
            }

            $schedules = Schedule::whereIn('id', (clone $classes)->select('schedule_id'))->orderBy('name')->pluck('name')->all();
            if ($schedules === []) {
                throw $refused;
            }

            throw ValidationException::withMessages([$field => trans_choice('schedules.still_used', $classes->count(), [
                'schedules' => Arr::join($schedules, ', ', ' '.__('common.and').' '),
            ])]);
        }
    }
}
