<?php

use Illuminate\Support\Facades\DB;

it('runs on PostgreSQL with PostGIS 3', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::scalar('select postgis_lib_version()'))->toStartWith('3.');
});

it('uses its own database, so running the tests never touches real data', function () {
    expect(DB::connection()->getDatabaseName())->toBe('lintas_test');
});

it('keeps database times in Jakarta time', function () {
    expect(DB::scalar("select current_setting('TimeZone')"))->toBe('Asia/Jakarta')
        ->and(config('app.timezone'))->toBe('Asia/Jakarta');
});
