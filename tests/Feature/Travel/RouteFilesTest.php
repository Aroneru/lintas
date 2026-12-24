<?php

use App\Gis\Import\LoadPlaces;
use App\Gis\Models\Zone;
use App\Support\Csv;
use App\Travel\Import\RouteFiles;
use App\Travel\Models\TravelPoint;
use App\Travel\Models\TravelRoute;
use App\Travel\ReferencePoints;
use App\Travel\Routing\Network;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

beforeEach(function () {
    app(LoadPlaces::class)->handle(base_path('data/seed'));
    $this->files = app(RouteFiles::class);
});

it('loads a way between any two zones in Bogor, and none to Sukabumi', function () {
    expect($this->files->load(base_path('data/seed')))->toBeTrue();

    $missing = DB::select(<<<'SQL'
        select a.code, b.code from zones a join zones b on b.id <> a.id
        where not exists (select from travel_routes where from_zone_id = a.id and to_zone_id = b.id)
            and 'sukabumi' not in (select campuses.code from campuses where campuses.id in (a.campus_id, b.campus_id))
        SQL);

    expect($missing)->toBe([])
        ->and(TravelPoint::count())->toBe(21)
        ->and(TravelRoute::distinct()->count(DB::raw('(from_zone_id, to_zone_id)')))->toBe(20 * 19)
        ->and(app(ReferencePoints::class)->outdated())->toBe([]);
});

it('knows the example of the research', function () {
    $this->files->load(base_path('data/seed'));
    $zone = fn (string $campus): int => Zone::whereRelation('campus', 'code', $campus)->sole()->id;

    $ride = TravelRoute::where(['from_zone_id' => $zone('cilibende'), 'to_zone_id' => $zone('baranangsiang'), 'network' => Network::Ride])->sole();

    expect(array_column($ride->steps, 'by'))->toBe(['walk', 'ride', 'walk'])
        ->and($ride->steps[1]['metres'])->toBeBetween(1_100, 1_900)
        ->and($ride->steps[1]['seconds'] / 60)->toBeBetween(3, 7)
        ->and(implode(' ', $ride->lines))->not->toContain('ride');
});

it('loads nothing twice, and never replaces newer routes', function () {
    $this->files->load(base_path('data/seed'));
    $before = TravelRoute::pluck('id')->all();

    expect($this->files->load(base_path('data/seed')))->toBeFalse()
        ->and(TravelRoute::pluck('id')->all())->toBe($before);

    TravelPoint::query()->update(['calculated_at' => now()->addYear()]);
    expect($this->files->load(base_path('data/seed')))->toBeFalse();

    TravelPoint::query()->update(['calculated_at' => '2026-12-01 12:00:00']);
    expect($this->files->load(base_path('data/seed')))->toBeTrue();
});

it('writes the same files as it reads', function () {
    $this->files->load(base_path('data/seed'));
    $folder = sys_get_temp_dir().'/lintas-routes-'.Str::random(8);
    File::ensureDirectoryExists("{$folder}/osm");

    try {
        $this->files->save($folder);

        foreach (['travel_points.csv', 'travel_routes.csv'] as $file) {
            expect(File::hash("{$folder}/osm/{$file}"))->toBe(File::hash(base_path("data/seed/osm/{$file}")));
        }
    } finally {
        File::deleteDirectory($folder);
    }
});

it('finds zones that got another code, and skips those that are gone', function () {
    $renamed = Zone::firstWhere('code', 'CCR');
    $renamed->update(['code' => 'CCR-1', 'details_edited' => true]);
    Zone::firstWhere('code', 'GYM')->delete();

    $this->files->load(base_path('data/seed'));

    expect(TravelPoint::count())->toBe(20)
        ->and(TravelRoute::whereBelongsTo($renamed, 'from')->where('network', Network::Ride)->count())->toBe(4)
        ->and(TravelRoute::whereBelongsTo($renamed, 'from')->where('network', Network::Walk)->count())->toBe(14);
});

it('comes with pick-up points that all have a campus', function () {
    $campuses = array_column(Csv::read(base_path('data/seed/campuses.csv')), 'campus');

    foreach (Csv::read(base_path('data/seed/pickup_points.csv')) as $row) {
        expect($campuses)->toContain($row['campus'])
            ->and((float) $row['lat'])->toBeBetween(-6.63, -6.53)
            ->and((float) $row['lon'])->toBeBetween(106.70, 106.83);
    }
});
