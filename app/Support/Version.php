<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Keeps people from overwriting a change that they haven't seen. A page sends
 * back the "updated_at" of what it shows, and that has to be the latest one.
 */
final class Version
{
    /**
     * Call this inside the transaction that saves the change. It locks the
     * row, so two people who save at the same moment can't both get through.
     *
     * @param  CarbonInterface|null  $seen  Null if there was nothing yet when the person looked
     *
     * @throws ValidationException
     */
    public static function check(Model $model, ?CarbonInterface $seen): void
    {
        $latest = $model->newQuery()->whereKey($model->getKey())->lockForUpdate()->value('updated_at');

        if ($latest === null && $seen !== null) {
            throw ValidationException::withMessages(['version' => __('common.gone')]);
        }

        if ($latest !== null && $seen?->equalTo($latest) !== true) {
            throw ValidationException::withMessages(['version' => __('common.changed_meanwhile')]);
        }
    }
}
