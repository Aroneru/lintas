<?php

namespace App\Academic;

use Illuminate\Support\Facades\DB;

/**
 * Lets one transaction at a time add or change courses, groups and lecturers.
 * So two people who use a new course at the same moment don't add it twice.
 */
final class NameLock
{
    /** Any fixed number works, as long as nothing else uses it. */
    private const int NUMBER = 7_200_502;

    public static function take(): void
    {
        DB::select('select pg_advisory_xact_lock(?)', [self::NUMBER]);
    }
}
