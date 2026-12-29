<?php

// The parts of the app only look in one direction: pages use rooms, rooms use
// places, and places use neither. That keeps the OpenStreetMap data apart and
// lets each part be tested on its own.

arch('places know nothing about rooms, travel times or pages')
    ->expect('App\Gis')
    ->not->toUse(['App\Academic', 'App\Http', 'App\Scheduling', 'App\Travel']);

arch('rooms, groups and lecturers know nothing about schedules, travel times or pages')
    ->expect('App\Academic')
    ->not->toUse(['App\Http', 'App\Scheduling', 'App\Travel']);

arch('travel times know nothing about rooms or pages')
    ->expect('App\Travel')
    ->not->toUse(['App\Academic', 'App\Http', 'App\Scheduling']);

arch('schedules know nothing about pages')
    ->expect('App\Scheduling')
    ->not->toUse('App\Http');

arch('minutes follow from plain values, without a database')
    ->expect(['App\Travel\TravelMatrix', 'App\Travel\Trip', 'App\Travel\RequiredGap', 'App\Travel\EnteredTime', 'App\Travel\PeakHours'])
    ->not->toUse(['Illuminate\Database', 'Illuminate\Support\Facades']);

arch('the scheduling rules only know themselves')
    ->expect('App\Validation')
    ->toOnlyUse('App\Validation');

arch('the scheduling rules have no clock and nothing random')
    ->expect('App\Validation')
    ->not->toUse(['date', 'hrtime', 'microtime', 'mt_rand', 'rand', 'random_int', 'shuffle', 'strtotime', 'time']);

arch('the change log knows nothing about what it records')
    ->expect('App\ChangeLog')
    ->not->toUse(['App\Academic', 'App\Gis', 'App\Http', 'App\Models', 'App\Scheduling', 'App\Travel', 'App\Validation']);

arch('nothing is left behind from debugging')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('environment variables are only read in config files')
    ->expect('env')
    ->not->toBeUsedIn('App');
