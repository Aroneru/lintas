<?php

use App\Enums\Role;
use App\Gis\Enums\Region;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use App\Travel\Enums\Mode;
use App\Travel\LoadTravelMatrix;
use App\Travel\Models\TravelOverride;
use App\Travel\Models\TravelPoint;
use App\Travel\Models\TravelRoute;
use App\Travel\Models\TravelRun;
use App\Travel\ReferencePoints;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

// Two zones on one campus, a second campus 12 km away, and a third one in Sukabumi.
beforeEach(function () {
    $campus = fn (string $name, int $order, Region $region): Campus => Campus::factory()
        ->create(['name' => "Kampus IPB {$name}", 'sort_order' => $order, 'region' => $region]);
    $satu = $campus('Satu', 1, Region::Bogor);

    $this->a = Zone::factory()->for($satu)->create(['code' => 'A', 'name' => 'Fakultas A']);
    $this->b = Zone::factory()->for($satu)->create(['code' => 'B', 'name' => 'Fakultas B']);
    $this->dua = Zone::factory()->for($campus('Dua', 2, Region::Bogor))->create(['code' => Zone::WHOLE_CAMPUS]);
    $this->jauh = Zone::factory()->for($campus('Jauh', 3, Region::Sukabumi))->create(['code' => Zone::WHOLE_CAMPUS]);

    $ways = fn (Zone $from, Zone $to): array => ['from_zone_id' => $from->id, 'to_zone_id' => $to->id];
    foreach ([[$this->a, $this->b], [$this->b, $this->a]] as [$from, $to]) {
        TravelRoute::factory()->create($ways($from, $to));
    }
    foreach ([$this->a, $this->b] as $zone) {
        TravelRoute::factory()->ride(minutes: 40, kilometres: 12)->create($ways($zone, $this->dua));
        TravelRoute::factory()->ride(minutes: 38, kilometres: 12)->create($ways($this->dua, $zone));
    }
});

function openTravel(string $address = '/travel', Role $role = Role::Student): TestResponse
{
    return test()->actingAs(User::factory()->withRole($role)->create())->get($address);
}

it('sends guests to the login page', function (string $address) {
    $this->get($address)->assertRedirect('/login');
})->with(['/travel', '/travel/data', '/travel/1/2']);

it('shows everyone how much time there must be between any two zones', function () {
    $page = openTravel()->assertOk();

    // On foot 9 minutes and 2 extra. By ojol 3 + 5 + 40 + 3 minutes and 5 extra,
    // and in peak hours 18 more for 12 km.
    expect($page->inertiaProps('tables'))->toBe([[
        'region' => 'bogor',
        'normal' => [
            [[5, 'walk', 'computed'], [11, 'walk', 'computed'], [56, 'ojol', 'computed']],
            [[11, 'walk', 'computed'], [5, 'walk', 'computed'], [56, 'ojol', 'computed']],
            [[54, 'ojol', 'computed'], [54, 'ojol', 'computed'], [5, 'walk', 'computed']],
        ],
        'peak' => [
            [[5, 'walk', 'computed'], [11, 'walk', 'computed'], [74, 'ojol', 'computed']],
            [[11, 'walk', 'computed'], [5, 'walk', 'computed'], [74, 'ojol', 'computed']],
            [[72, 'ojol', 'computed'], [72, 'ojol', 'computed'], [5, 'walk', 'computed']],
        ],
    ]]);
});

it('names the zones in the same order as the table, and also those too far away', function () {
    expect(openTravel()->inertiaProps('campuses'))->toBe([
        ['name' => 'Kampus IPB Satu', 'region' => 'bogor', 'zones' => [
            ['id' => $this->a->id, 'code' => 'A', 'name' => 'Fakultas A'],
            ['id' => $this->b->id, 'code' => 'B', 'name' => 'Fakultas B'],
        ]],
        ['name' => 'Kampus IPB Dua', 'region' => 'bogor', 'zones' => [['id' => $this->dua->id, 'code' => null, 'name' => $this->dua->name]]],
        ['name' => 'Kampus IPB Jauh', 'region' => 'sukabumi', 'zones' => [['id' => $this->jauh->id, 'code' => null, 'name' => $this->jauh->name]]],
    ]);
});

it('marks what people measured or set by hand', function () {
    TravelRun::factory()->create(['from_zone_id' => $this->a->id, 'to_zone_id' => $this->dua->id, 'minutes' => 45]);
    TravelOverride::factory()->create(['from_zone_id' => $this->a->id, 'to_zone_id' => $this->b->id, 'mode' => Mode::Walk, 'minutes' => 7]);

    expect(openTravel()->inertiaProps('tables.0.normal'))->toBe([
        [[5, 'walk', 'computed'], [9, 'walk', 'manual'], [50, 'ojol', 'measured']],
        // The same walk the other way.
        [[9, 'walk', 'manual'], [5, 'walk', 'computed'], [56, 'ojol', 'computed']],
        [[54, 'ojol', 'computed'], [54, 'ojol', 'computed'], [5, 'walk', 'computed']],
    ]);
});

it('has the same numbers as the matrix that checks schedules', function () {
    $matrix = app(LoadTravelMatrix::class)->handle();
    $page = openTravel();
    $zones = [$this->a->id, $this->b->id, $this->dua->id];

    foreach (['normal' => false, 'peak' => true] as $name => $peak) {
        foreach ($zones as $row => $from) {
            foreach ($zones as $column => $to) {
                expect($page->inertiaProps("tables.0.{$name}.{$row}.{$column}.0"))->toBe($matrix->gap($from, $to, $peak)->minutes());
            }
        }
    }
});

it('says which times are missing or out of date to people who can do something about it', function () {
    foreach (app(ReferencePoints::class)->current() as $point) {
        $point->fill(['calculated_at' => now()])->unsetRelation('zone')->save();
    }
    expect(openTravel(role: Role::Scheduler)->inertiaProps('problems'))->toBe(['missing' => [], 'outdated' => []]);

    $new = Zone::factory()->for($this->dua->campus)->create();
    $page = openTravel(role: Role::Scheduler);

    expect($page->inertiaProps('problems.outdated'))->toBe([$new->id])
        ->and($page->inertiaProps('problems.missing'))->toHaveCount(2 * 3)->toContain([$this->a->id, $new->id], [$new->id, $this->a->id])
        // Everyone sees in the table that there is no time.
        ->and(collect(openTravel()->inertiaProps('tables.0.normal'))->flatten(1)->filter(fn (?array $cell): bool => $cell === null))->toHaveCount(2 * 3)
        ->and(openTravel()->inertiaProps('problems'))->toBeNull();
});

it('says when the routes were calculated, and from which map', function () {
    expect(openTravel()->assertOk()->inertiaProps('calculated'))->toBeNull();

    TravelPoint::create(['zone_id' => $this->a->id, 'location' => $this->a->shape->getPolygons()[0]->getLineStrings()[0]->getPoints()[0], 'map_date' => '2026-12-20 21:00', 'calculated_at' => '2026-12-24 09:30']);

    expect(openTravel()->inertiaProps('calculated'))->toBe(['date' => '24 Desember 2026', 'map_date' => '20 Desember 2026']);

    $this->actingAs(User::factory()->create(['locale' => 'en']));
    expect($this->get('/travel')->inertiaProps('calculated'))->toBe(['date' => '24 December 2026', 'map_date' => '20 December 2026']);
});

it('sends the table again only after something changed', function () {
    $version = openTravel()->inertiaPage()['version'];
    $visit = function (array $known = []) use ($version): array {
        $page = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Except-Once-Props' => implode(',', $known)])
            ->get('/travel')->assertOk()->json();

        return [array_key_exists('tables', $page['props']), array_keys($page['onceProps'])];
    };

    [$sent, $keys] = $visit();
    expect($sent)->toBeTrue()->and($visit($keys)[0])->toBeFalse();

    TravelOverride::factory()->create(['from_zone_id' => $this->a->id, 'to_zone_id' => $this->b->id]);
    expect($visit($keys)[0])->toBeTrue();

    $keys = $visit()[1];
    TravelOverride::query()->delete();
    expect($visit($keys)[0])->toBeTrue();
});

it('opens the two zones that someone chose in the form', function () {
    openTravel("/travel?from={$this->a->id}&to={$this->dua->id}")->assertRedirect("/travel/{$this->a->id}/{$this->dua->id}");
    openTravel('/travel?from=&to=5')->assertOk();
    openTravel('/travel?from=abc&to=5')->assertOk();
});

it('shows how the minutes between two zones add up', function () {
    $page = openTravel("/travel/{$this->a->id}/{$this->dua->id}")->assertOk();

    expect($page->inertiaProps('from'))->toBe($this->a->id)
        ->and($page->inertiaProps('to'))->toBe($this->dua->id)
        ->and($page->inertiaProps('gap.normal'))->toBe([
            'minutes' => 56,
            'buffer' => 5,
            'trip' => [
                'mode' => 'ojol',
                'origin' => 'computed',
                'minutes' => 51,
                'other_way' => false,
                'parts' => [
                    ['kind' => 'walk', 'minutes' => 3, 'to' => 'Gerbang Contoh'],
                    ['kind' => 'pickup', 'minutes' => 5, 'to' => null],
                    ['kind' => 'ride', 'minutes' => 40, 'to' => 'Pintu Contoh'],
                    ['kind' => 'walk', 'minutes' => 3, 'to' => null],
                ],
            ],
        ])
        ->and($page->inertiaProps('gap.peak.minutes'))->toBe(74);
});

it('shows every way to travel, also those without a time', function () {
    TravelRun::factory()->create(['from_zone_id' => $this->a->id, 'to_zone_id' => $this->dua->id, 'mode' => Mode::Bus, 'minutes' => 62]);

    $modes = openTravel("/travel/{$this->a->id}/{$this->dua->id}")->inertiaProps('modes');
    $summary = array_map(fn (array $row): array => [$row['mode'], $row['normal']['minutes'] ?? null, $row['peak']['minutes'] ?? null, $row['normal']['origin'] ?? null], $modes);

    expect($summary)->toBe([
        ['walk', null, null, null],
        ['ojol', 51, 69, 'computed'],
        ['car', 65, 83, 'computed'],
        ['angkot', 91, 109, 'computed'],
        ['bus', 62, 80, 'measured'],
    ]);
});

it('has the stored routes for the map, and never asks a routing service for them', function () {
    Http::fake();
    TravelRoute::factory()->create(['from_zone_id' => $this->a->id, 'to_zone_id' => $this->dua->id]);

    expect(openTravel("/travel/{$this->a->id}/{$this->dua->id}")->assertOk()->inertiaProps('routes'))->toBe([
        ['network' => 'walk', 'steps' => [['by' => 'walk', 'to' => null, 'metres' => 600, 'line' => 'walk']]],
        ['network' => 'ride', 'steps' => [
            ['by' => 'walk', 'to' => 'Gerbang Contoh', 'metres' => 200, 'line' => 'walk'],
            ['by' => 'ride', 'to' => 'Pintu Contoh', 'metres' => 12000, 'line' => 'ride'],
            ['by' => 'walk', 'to' => null, 'metres' => 200, 'line' => 'walk'],
        ]],
    ])->and(openTravel("/travel/{$this->a->id}/{$this->a->id}")->inertiaProps('routes'))->toBe([]);

    Http::assertNothingSent();
});

it('shows what people entered, when and why, only to those who can change it', function () {
    $entered = ['from_zone_id' => $this->a->id, 'to_zone_id' => $this->dua->id, 'user_id' => User::factory()->create(['name' => 'Penjadwal Contoh'])->id];
    $override = TravelOverride::factory()->create([...$entered, 'minutes' => 30, 'peak_minutes' => 45, 'reason' => 'Jembatan ditutup', 'updated_at' => '2026-12-20 09:00']);
    $run = TravelRun::factory()->create([...$entered, 'started_at' => '2026-12-17 10:00', 'minutes' => 41, 'note' => 'Hujan deras']);
    // The way back is another trip.
    TravelRun::factory()->create(['from_zone_id' => $this->dua->id, 'to_zone_id' => $this->a->id]);

    $address = "/travel/{$this->a->id}/{$this->dua->id}";
    expect(openTravel($address, Role::Scheduler)->assertOk()->inertiaProps('entered'))->toBe([
        'overrides' => [[
            'id' => $override->id,
            'mode' => 'ojol',
            'minutes' => 30,
            'peak_minutes' => 45,
            'reason' => 'Jembatan ditutup',
            'updated_at' => '2026-12-20T09:00:00+07:00',
            'by' => 'Penjadwal Contoh',
        ]],
        'runs' => [[
            'id' => $run->id,
            'mode' => 'ojol',
            'minutes' => 41,
            'started_at' => '2026-12-17T10:00:00+07:00',
            'in_peak' => false,
            'note' => 'Hujan deras',
            'by' => 'Penjadwal Contoh',
        ]],
    ]);

    $page = openTravel($address)->assertOk();
    expect($page->inertiaProps('entered'))->toBeNull()
        ->and($page->getContent())->not->toContain('Penjadwal Contoh', 'Jembatan', 'Hujan');
});

it('lists the newest measurement first, and says which were in peak hours', function () {
    $run = fn (string $moment, Mode $mode): TravelRun => TravelRun::factory()
        ->create(['from_zone_id' => $this->a->id, 'to_zone_id' => $this->dua->id, 'started_at' => $moment, 'mode' => $mode]);
    // A Thursday morning. Traffic doesn't make a walk longer.
    $run('2026-12-17 07:00', Mode::Ojol);
    $run('2026-12-17 08:30', Mode::Ojol);
    $run('2026-12-17 08:00', Mode::Walk);

    $runs = openTravel("/travel/{$this->a->id}/{$this->dua->id}", Role::Scheduler)->inertiaProps('entered.runs');

    expect(array_map(fn (array $run): array => [$run['started_at'], $run['in_peak'], $run['by']], $runs))->toBe([
        ['2026-12-17T08:30:00+07:00', false, null],
        ['2026-12-17T08:00:00+07:00', false, null],
        ['2026-12-17T07:00:00+07:00', true, null],
    ]);
});

it('has nothing to enter where nobody travels', function () {
    expect(openTravel("/travel/{$this->a->id}/{$this->jauh->id}", Role::Scheduler)->inertiaProps('entered'))->toBeNull()
        ->and(openTravel("/travel/{$this->a->id}/{$this->a->id}", Role::Scheduler)->inertiaProps('entered'))->toBeNull()
        ->and(openTravel("/travel/{$this->a->id}/{$this->b->id}", Role::Scheduler)->inertiaProps('entered'))->toBe(['overrides' => [], 'runs' => []]);
});

it('has only the minutes from the settings inside one zone', function () {
    $page = openTravel("/travel/{$this->a->id}/{$this->a->id}")->assertOk();

    expect($page->inertiaProps('gap.normal.trip.parts'))->toBe([['kind' => 'within', 'minutes' => 3, 'to' => null]])
        ->and($page->inertiaProps('modes'))->toBe([]);
});

it('has nothing between two regions', function () {
    $page = openTravel("/travel/{$this->a->id}/{$this->jauh->id}")->assertOk();

    expect($page->inertiaProps('gap'))->toBe(['normal' => null, 'peak' => null])
        ->and($page->inertiaProps('modes'))->toBe([]);
});

it('does not know zones that are gone', function () {
    openTravel("/travel/{$this->a->id}/999999")->assertNotFound();
});

it('gives all times as a file, without anything about people', function () {
    $scheduler = User::factory()->withRole(Role::Scheduler)->create(['name' => 'Penjadwal Contoh']);
    TravelOverride::factory()->create(['from_zone_id' => $this->a->id, 'to_zone_id' => $this->dua->id, 'minutes' => 30, 'reason' => 'Alasan rahasia', 'user_id' => $scheduler->id]);
    TravelRun::factory()->create(['from_zone_id' => $this->b->id, 'to_zone_id' => $this->dua->id, 'minutes' => 45, 'note' => 'Catatan rahasia', 'user_id' => $scheduler->id]);

    $file = openTravel('/travel/data')->assertOk()->assertDownload('lintas-waktu-tempuh.csv')->streamedContent();
    $lines = explode("\n", trim($file));

    // Two walks, and four rides by ojol, car and angkot.
    expect($lines)->toHaveCount(1 + 2 + 4 * 3)
        ->and($lines[0])->toBe('from_campus,from_zone,to_campus,to_zone,mode,minutes,origin,peak_minutes,peak_origin,license')
        ->and($lines[1])->toBe('Satu,A,Satu,B,walk,9,computed,9,computed,"ODbL 1.0, © OpenStreetMap contributors"')
        ->and($lines[2])->toBe('Satu,A,Dua,,ojol,30,manual,48,manual,"ODbL 1.0, © OpenStreetMap contributors"')
        ->and($file)->toContain('Satu,B,Dua,,ojol,45,measured,63,measured')
        ->not->toContain('Penjadwal', 'rahasia');
});

it('keeps spreadsheets from running a zone code as a formula', function () {
    $this->a->update(['code' => '=1+1']);

    expect(openTravel('/travel/data')->streamedContent())->toContain("Satu,'=1+1,Satu,B,walk");
});
