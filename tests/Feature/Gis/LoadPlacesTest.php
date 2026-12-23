<?php

use App\Gis\Enums\ShapeSource;
use App\Gis\Import\LoadPlaces;
use App\Gis\Import\LoadReport;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Gate;
use App\Gis\Models\Zone;
use App\Support\Csv;
use Database\Factories\Square;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** Loads the real files from data/seed. */
function loadPlaces(bool $resetShapes = false): LoadReport
{
    return app(LoadPlaces::class)->handle(base_path('data/seed'), $resetShapes);
}

it('loads the six campuses with their zones, buildings and gates', function () {
    $report = loadPlaces();

    expect(Campus::orderBy('sort_order')->pluck('code')->all())
        ->toBe(['dramaga', 'taman-kencana', 'gunung-gede', 'cilibende', 'baranangsiang', 'sukabumi'])
        ->and(Zone::count())->toBe(21)
        ->and(Building::count())->toBe(940)
        ->and(Gate::count())->toBe(59)
        ->and($report->created())->toBe(6 + 21 + 940 + 59);

    $cilibende = Campus::firstWhere('code', 'cilibende');
    expect($cilibende->main_units)->toEqual(['id' => 'Sekolah Vokasi', 'en' => 'Sekolah Vokasi'])
        ->and($cilibende->official_area_ha)->toBe(3.2)
        ->and(Building::firstWhere('code', 'GWW')->name)->toBe('Graha Widya Wisuda');
});

it('changes nothing the second time', function () {
    loadPlaces();
    $report = loadPlaces();

    expect($report->created())->toBe(0)
        ->and($report->updated())->toBe(0)
        ->and($report->tables['buildings']['unchanged'])->toBe(940);
});

it('keeps what people changed, unless the shapes are reset', function () {
    loadPlaces();
    $building = Building::firstWhere('osm_id', 'way/44354720');
    $original = $building->shape;
    $drawn = Square::shape(50);
    $building->update(['name' => 'Nama yang benar', 'details_edited' => true, 'shape' => $drawn, 'shape_source' => ShapeSource::Manual]);
    $zone = Zone::firstWhere('code', 'CCR');
    $zone->update(['code' => 'CCR-1', 'details_edited' => true]);

    loadPlaces();
    expect($building->fresh()->name)->toBe('Nama yang benar')
        ->and($building->fresh()->shape)->toEqual($drawn)
        ->and($zone->fresh()->code)->toBe('CCR-1')
        ->and(Zone::count())->toBe(21);

    loadPlaces(resetShapes: true);
    expect($building->fresh()->shape)->toEqual($original)
        ->and($building->fresh()->shape_source)->toBe(ShapeSource::Osm)
        ->and($building->fresh()->name)->toBe('Nama yang benar');
});

it('names the buildings that have no name in OpenStreetMap, with names that say they are made up', function () {
    loadPlaces();

    $named = fn (array $osmIds) => Building::whereIn('osm_id', $osmIds)->orderBy('osm_id')->pluck('name')->all();
    $withRooms = collect(Csv::read(base_path('data/seed/rooms_synthetic.csv')))->pluck('osm_building')->unique();
    $smallCampuses = ['cilibende', 'gunung-gede', 'sukabumi', 'taman-kencana'];

    expect($named(['way/161505677', 'way/161505696', 'way/161505700']))->toBe(['Gedung CB', 'Gedung CA', 'Gedung Fiktif A'])
        ->and(Building::where('name_invented', true)->count())->toBe(120)
        ->and(Building::where('name_invented', true)->where('name', 'not like', 'Gedung Fiktif %')->count())->toBe(0)
        ->and(Building::whereHas('campus', fn ($query) => $query->whereIn('code', $smallCampuses))->whereNull('name')->count())->toBe(0)
        ->and(Building::whereIn('osm_id', $withRooms)->whereNull('name')->count())->toBe(0)
        ->and(Building::whereRelation('campus', 'code', 'dramaga')->whereNull('name')->count())->toBe(643);
});

it('takes the name from OpenStreetMap over a name from the file', function () {
    $folder = sys_get_temp_dir().'/lintas-seed-'.Str::random(8);
    File::copyDirectory(base_path('data/seed'), $folder);
    File::append("{$folder}/building_names.csv", "way/44354720,dramaga,Gedung Fiktif ZZ,made up\n");

    try {
        app(LoadPlaces::class)->handle($folder);
    } finally {
        File::deleteDirectory($folder);
    }

    expect(Building::firstWhere('osm_id', 'way/44354720')->name)->toBe('Graha Widya Wisuda');
});

it('puts every Dramaga building in the same zone as the research did', function () {
    loadPlaces();

    $expected = collect(File::json(base_path('data/seed/osm/buildings.geojson'))['features'])
        ->pluck('properties')
        ->where('campus', 'dramaga')
        ->mapWithKeys(fn (array $building) => [$building['osm_id'] => $building['zone'] ?? null]);

    $actual = Building::with('zone:id,code')
        ->whereRelation('campus', 'code', 'dramaga')
        ->get(['id', 'osm_id', 'zone_id'])
        ->mapWithKeys(fn (Building $building) => [$building->osm_id => $building->zone?->code]);

    expect($actual->sortKeys()->all())->toBe($expected->sortKeys()->all());
});

it('gives a campus without zones one zone that follows its outline', function () {
    loadPlaces();
    $campus = Campus::firstWhere('code', 'cilibende');
    $zone = $campus->zones()->sole();

    expect($zone->code)->toBe('KAMPUS')
        ->and($zone->shape)->toEqual($campus->shape)
        ->and($zone->shape_source)->toBe(ShapeSource::Campus)
        ->and($campus->buildings()->whereNull('zone_id')->count())->toBe(0);
});

it('marks zones that are only a guess', function () {
    loadPlaces();

    expect(Zone::where('shape_source', ShapeSource::Estimate)->orderBy('code')->pluck('code')->all())
        ->toBe(['AHN', 'CCR', 'FKGIZI', 'GWW']);
});

it('measures areas on a map in metres', function () {
    loadPlaces();

    $hectares = DB::scalar("select ST_Area(ST_Transform(shape, 32748)) / 10000 from campuses where code = 'dramaga'");

    expect((float) $hectares)->toEqualWithDelta(263.07, 2.6);
});

it('refuses an outline that crosses itself', function () {
    DB::transaction(fn () => Zone::factory()->create([
        'shape' => DB::raw("ST_Multi(ST_GeomFromText('POLYGON((0 0, 1 1, 1 0, 0 1, 0 0))', 4326))"),
    ]));
})->throws(QueryException::class, 'zones_shape_valid');
