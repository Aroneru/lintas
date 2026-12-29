<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Saves many models of one kind with about as many queries as one. Models
 * don't tell anyone about it, so there are no events.
 */
final class Bulk
{
    /**
     * @param  list<Model>  $models  New ones get their number here
     */
    public static function save(array $models): void
    {
        if ($models === []) {
            return;
        }

        self::giveNumbers(array_values(array_filter($models, fn (Model $model): bool => ! $model->exists)));

        foreach ($models as $model) {
            $model->setUpdatedAt($now = $model->freshTimestamp());
            if (! $model->exists) {
                $model->setCreatedAt($now);
            }
        }

        foreach (array_chunk($models, 1000) as $chunk) {
            DB::table($models[0]->getTable())->upsert(array_map(fn (Model $model): array => $model->getAttributes(), $chunk), 'id');
        }

        foreach ($models as $model) {
            $model->exists = true;
            $model->syncOriginal();
        }
    }

    /**
     * Puts these rows in the place of everything that these models have in a
     * table, such as the facilities of rooms.
     *
     * @param  string  $column  Where the table has the number of the model
     * @param  list<Model>  $models
     * @param  list<array<string, int|string|null>>  $rows
     */
    public static function replace(string $table, string $column, array $models, array $rows): void
    {
        DB::table($table)->whereIn($column, array_map(fn (Model $model): mixed => $model->getKey(), $models))->delete();

        foreach (array_chunk($rows, 5000) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    /**
     * With its number, a new model can be saved in one query with all others.
     *
     * @param  list<Model>  $models
     */
    private static function giveNumbers(array $models): void
    {
        if ($models === []) {
            return;
        }

        $numbers = DB::select(
            "select nextval(pg_get_serial_sequence(?, 'id')) as id from generate_series(1, ?)",
            [$models[0]->getTable(), count($models)],
        );

        foreach ($models as $index => $model) {
            $model->setAttribute('id', $numbers[$index]->id);
        }
    }
}
