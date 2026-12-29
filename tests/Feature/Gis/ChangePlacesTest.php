<?php

use App\Academic\Models\Room;
use App\Enums\Role;
use App\Gis\Enums\ShapeSource;
use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Models\User;
use Database\Factories\Square;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->campus = Campus::factory()->create(['code' => 'contoh', 'name' => 'Kampus Contoh']);
    $this->zone = Zone::factory()->for($this->campus)->create(['code' => 'A', 'name' => 'Zona A']);
    $this->building = Building::factory()->for($this->campus)->create(['name' => 'Gedung Satu', 'osm_id' => 'way/1']);
    $this->actingAs(User::factory()->withRole(Role::RoomManager)->create());
});

/** A bow tie: the second and third corner are swapped, so two sides cross in the middle. */
function bowTie(): array
{
    $shape = Square::geoJson(100);
    [$shape['coordinates'][0][1], $shape['coordinates'][0][2]] = [$shape['coordinates'][0][2], $shape['coordinates'][0][1]];

    return $shape;
}

/** A circle, so a shape can have many points without crossing itself. */
function circle(int $points): array
{
    $ring = array_map(fn (int $i): array => [
        Square::LONGITUDE + 0.001 * cos(2 * M_PI * $i / $points),
        Square::LATITUDE + 0.001 * sin(2 * M_PI * $i / $points),
    ], range(0, $points - 1));

    return ['type' => 'Polygon', 'coordinates' => [[...$ring, $ring[0]]]];
}

/** Latitude first, the usual mistake with pasted coordinates. */
function swapped(array $shape): array
{
    $shape['coordinates'][0] = array_map(array_reverse(...), $shape['coordinates'][0]);

    return $shape;
}

it('is only for roles that may edit shapes', function (Role $role, bool $allowed) {
    $this->actingAs(User::factory()->withRole($role)->create());

    $requests = [
        ['PATCH', '/map/campuses/contoh'],
        ['POST', '/map/campuses/contoh/zones'],
        ['PATCH', "/map/zones/{$this->zone->id}"],
        ['DELETE', "/map/zones/{$this->zone->id}"],
        ['POST', '/map/campuses/contoh/buildings'],
        ['PATCH', "/map/buildings/{$this->building->id}"],
        ['DELETE', "/map/buildings/{$this->building->id}"],
    ];

    foreach ($requests as [$method, $url]) {
        $response = $this->call($method, $url);
        $allowed ? $response->assertRedirect() : $response->assertForbidden();
    }
})->with([
    [Role::Student, false],
    [Role::Lecturer, false],
    [Role::DepartmentAdmin, false],
    [Role::Scheduler, true],
    [Role::RoomManager, true],
    [Role::SuperAdmin, true],
]);

it('says what is wrong with an outline', function (Closure $shape, string $message) {
    $this->post('/map/campuses/contoh/buildings', ['name' => 'Baru', 'shape' => $shape()])
        ->assertSessionHasErrors(['shape' => $message]);

    expect(Building::count())->toBe(1);
})->with([
    'no outline' => [fn () => null, 'Garis batas wajib diisi.'],
    'a point' => [fn () => ['type' => 'Point', 'coordinates' => [106.8, -6.6]], 'Garis batas ini bukan Polygon atau MultiPolygon GeoJSON yang lengkap.'],
    'text' => [fn () => 'POLYGON((0 0))', 'Garis batas ini bukan Polygon atau MultiPolygon GeoJSON yang lengkap.'],
    'words instead of numbers' => [fn () => ['type' => 'Polygon', 'coordinates' => [[['a', 'b'], ['c', 'd'], ['e', 'f'], ['a', 'b']]]], 'Garis batas ini bukan Polygon atau MultiPolygon GeoJSON yang lengkap.'],
    'not closed' => [fn () => ['type' => 'Polygon', 'coordinates' => [array_slice(Square::geoJson(20)['coordinates'][0], 0, 4)]], 'Garis batas ini bukan Polygon atau MultiPolygon GeoJSON yang lengkap.'],
    'one level too few' => [fn () => ['type' => 'Polygon', 'coordinates' => Square::geoJson(20)['coordinates'][0]], 'Garis batas ini bukan Polygon atau MultiPolygon GeoJSON yang lengkap.'],
    'empty' => [fn () => ['type' => 'MultiPolygon', 'coordinates' => []], 'Garis batas ini bukan Polygon atau MultiPolygon GeoJSON yang lengkap.'],
    'too many points' => [fn () => circle(2000), 'Garis batas ini punya 2.001 titik. Paling banyak 2.000.'],
    'swapped coordinates' => [fn () => swapped(Square::geoJson(20)), 'Lintang dan bujur tertukar. Tulis bujur dulu, misalnya [106.73, -6.56].'],
    'another country' => [fn () => ['type' => 'Polygon', 'coordinates' => [[[4.0, 52.0], [4.1, 52.0], [4.1, 52.1], [4.0, 52.0]]]], 'Garis batas ini ada di luar Indonesia.'],
    'another campus' => [fn () => Square::geoJson(20, east: 600), 'Garis batas ini tidak menyentuh Kampus Contoh.'],
    'crossing itself' => [fn () => bowTie(), 'Garis batas ini memotong dirinya sendiri di dekat [106.8, -6.6].'],
    'a hole outside' => [fn () => ['type' => 'Polygon', 'coordinates' => [Square::geoJson(20)['coordinates'][0], Square::geoJson(5, east: 40)['coordinates'][0]]], 'Garis batas ini tidak bisa dipakai. Periksa bagian di dekat [106.800339, -6.600023].'],
    'too small' => [fn () => Square::geoJson(1.2), 'Luasnya hanya 1,4 m². Paling kecil 4 m².'],
    'too large' => [fn () => Square::geoJson(400), 'Luasnya 16 ha. Paling besar 10 ha.'],
]);

it('points at the place where an outline crosses itself', function () {
    $this->post('/map/campuses/contoh/buildings', ['name' => 'Baru', 'shape' => bowTie()])
        ->assertSessionHasErrors(['shape_at' => '106.8,-6.6']);
});

it('allows larger outlines for zones, up to 1,000 hectares', function () {
    $this->post('/map/campuses/contoh/zones', ['code' => 'B', 'name' => 'Zona B', 'shape' => Square::geoJson(3000)])
        ->assertSessionHasNoErrors();
    $this->post('/map/campuses/contoh/zones', ['code' => 'C', 'name' => 'Zona C', 'shape' => Square::geoJson(3200)])
        ->assertSessionHasErrors(['shape' => 'Luasnya 1.024,4 ha. Paling besar 1.000 ha.']);
});

it('accepts an outline of 2,000 points, with holes and several parts', function () {
    $this->post('/map/campuses/contoh/buildings', ['name' => 'Bundar', 'shape' => circle(1999)])
        ->assertSessionHasNoErrors();

    $this->post('/map/campuses/contoh/buildings', ['name' => 'Dua sayap', 'shape' => ['type' => 'MultiPolygon', 'coordinates' => [
        [Square::geoJson(40)['coordinates'][0], Square::geoJson(10)['coordinates'][0]],
        Square::geoJson(20, east: 60)['coordinates'],
    ]]])->assertSessionHasNoErrors();

    $area = DB::scalar("select ST_Area(ST_Transform(shape, 32748)) from buildings where name = 'Dua sayap'");
    expect($area)->toBeBetween(1880, 1920);
});

it('adds a building, puts it in a zone and opens it on the map', function () {
    $response = $this->post('/map/campuses/contoh/buildings', [
        'name' => '  Gedung   Baru ',
        'code' => 'gb ',
        'levels' => 3,
        'shape' => Square::geoJson(30, east: 20),
    ]);

    $building = Building::firstWhere('name', 'Gedung Baru');
    $response->assertRedirect("/map/contoh?building={$building->id}")->assertSessionHasNoErrors();
    expect($building)
        ->code->toBe('GB')
        ->levels->toBe(3)
        ->zone_id->toBe($this->zone->id)
        ->shape_source->toBe(ShapeSource::Manual)
        ->details_edited->toBeTrue();
});

it('needs a name for a new building, but not for one that is already on the map', function () {
    $unnamed = Building::factory()->for($this->campus)->create(['name' => null]);

    $this->post('/map/campuses/contoh/buildings', ['shape' => Square::geoJson(30)])
        ->assertSessionHasErrors(['name' => 'Nama wajib diisi.']);
    $this->patch("/map/buildings/{$unnamed->id}", ['version' => $unnamed->updated_at->toJSON(), 'shape' => Square::geoJson(30)])
        ->assertSessionHasNoErrors();
});

it('refuses a code that another place on the campus has', function () {
    Building::factory()->for($this->campus)->create(['code' => 'GWW']);
    Building::factory()->create(['code' => 'CCR']);

    $this->post('/map/campuses/contoh/buildings', ['name' => 'Baru', 'code' => 'gww', 'shape' => Square::geoJson(30)])
        ->assertSessionHasErrors(['code' => 'Kode sudah dipakai.']);
    $this->post('/map/campuses/contoh/buildings', ['name' => 'Baru', 'code' => 'CCR', 'shape' => Square::geoJson(30)])
        ->assertSessionHasNoErrors();
    $this->post('/map/campuses/contoh/zones', ['code' => 'a', 'name' => 'Zona lain', 'shape' => Square::geoJson(30)])
        ->assertSessionHasErrors(['code' => 'Kode sudah dipakai.']);
    // Its own code is fine.
    $this->patch("/map/zones/{$this->zone->id}", ['version' => $this->zone->updated_at->toJSON(), 'code' => 'A', 'name' => 'Zona Aa'])
        ->assertSessionHasNoErrors();
});

it('writes both outlines and their sizes in the change log', function () {
    $this->patch("/map/buildings/{$this->building->id}", [
        'version' => $this->building->updated_at->toJSON(),
        'name' => 'Gedung Satu',
        'shape' => Square::geoJson(40),
    ])->assertRedirect("/map/contoh?building={$this->building->id}")->assertSessionHasNoErrors();

    $entry = Activity::sole();
    expect($entry)
        ->event->toBe('updated')
        ->subject_type->toBe('building')
        ->causer_id->toBe(auth()->id())
        ->and($entry->attribute_changes['old']['area_m2'])->toBeBetween(398, 402)
        ->and($entry->attribute_changes['attributes']['area_m2'])->toBeBetween(1595, 1605)
        ->and($entry->attribute_changes['old']['shape'])->toContain('MultiPolygon')
        ->and(array_keys($entry->attribute_changes['attributes']))->toEqualCanonicalizing(['shape', 'area_m2'])
        ->and($this->building->fresh())
        ->shape_source->toBe(ShapeSource::Manual)
        ->details_edited->toBeFalse();
});

it('changes only the details when no outline is sent', function () {
    $this->patch("/map/buildings/{$this->building->id}", [
        'version' => $this->building->updated_at->toJSON(),
        'name' => 'Gedung Dua',
        'code' => '',
        'other_names' => 'Gedung lama',
    ])->assertSessionHasNoErrors();

    expect($this->building->fresh())
        ->name->toBe('Gedung Dua')
        ->code->toBeNull()
        ->other_names->toBe('Gedung lama')
        ->shape_source->toBe(ShapeSource::Osm)
        ->details_edited->toBeTrue()
        ->shape->toEqual($this->building->shape);
});

it('takes a typed name as a real one, but keeps an invented name that nobody changed', function () {
    $this->building->update(['name' => 'Gedung Fiktif A', 'name_invented' => true]);
    $change = fn (array $details) => $this->patch("/map/buildings/{$this->building->id}", [
        'version' => $this->building->fresh()->updated_at->toJSON(),
        'name' => $this->building->fresh()->name,
        ...$details,
    ])->assertSessionHasNoErrors();

    $change(['levels' => 3]);
    expect($this->building->fresh()->name_invented)->toBeTrue();

    $change(['name' => 'Gedung CC']);
    expect($this->building->fresh())
        ->name->toBe('Gedung CC')
        ->name_invented->toBeFalse();
});

it('refuses a change when someone else was first', function () {
    $seen = $this->building->updated_at->toJSON();
    $this->travel(5)->seconds();
    $this->patch("/map/buildings/{$this->building->id}", ['version' => $seen, 'name' => 'Yang pertama'])->assertSessionHasNoErrors();

    $this->patch("/map/buildings/{$this->building->id}", ['version' => $seen, 'name' => 'Yang kedua', 'shape' => Square::geoJson(40)])
        ->assertSessionHasErrors(['version' => 'Orang lain baru saja mengubah data ini, jadi perubahan Anda belum disimpan. Muat data terbaru, lalu ulangi.']);
    $this->patch("/map/buildings/{$this->building->id}", ['name' => 'Tanpa versi'])->assertSessionHasErrors('version');

    expect($this->building->fresh())->name->toBe('Yang pertama')->shape->toEqual($this->building->shape)
        ->and(Activity::count())->toBe(1);
});

it('says so when someone else deleted the place', function () {
    $this->building->delete();

    $this->from('/map/contoh')->patch("/map/buildings/{$this->building->id}", ['name' => 'Terlambat'])
        ->assertRedirect('/map/contoh')
        ->assertSessionHasErrors(['version' => 'Data ini sudah dihapus orang lain.']);
});

it('moves buildings to another zone when a zone moves', function () {
    $this->patch("/map/buildings/{$this->building->id}", ['version' => $this->building->updated_at->toJSON(), 'shape' => Square::geoJson(20)]);
    expect($this->building->fresh()->zone_id)->toBe($this->zone->id);

    $this->patch("/map/zones/{$this->zone->id}", [
        'version' => $this->zone->updated_at->toJSON(),
        'code' => 'A',
        'name' => 'Zona A',
        'shape' => Square::geoJson(100, east: 300),
    ])->assertRedirect("/map/contoh?zone={$this->zone->id}")->assertSessionHasNoErrors();

    expect($this->building->fresh()->zone_id)->toBeNull();
});

it('changes the outline of a campus, and the zone that follows it', function () {
    $follows = Zone::factory()->for($this->campus)->create(['code' => Zone::WHOLE_CAMPUS, 'shape' => $this->campus->shape, 'shape_source' => ShapeSource::Campus]);

    $this->patch('/map/campuses/contoh', ['version' => $this->campus->updated_at->toJSON(), 'shape' => Square::geoJson(800)])
        ->assertRedirect('/map/contoh')
        ->assertSessionHasNoErrors();

    expect($this->campus->fresh())->shape->toEqual(Square::shape(800))->shape_source->toBe(ShapeSource::Manual)
        ->and($follows->fresh()->shape)->toEqual(Square::shape(800))
        ->and(Activity::sole()->subject_type)->toBe('campus');

    // Somewhere else entirely must be a mistake.
    $this->patch('/map/campuses/contoh', ['version' => $this->campus->fresh()->updated_at->toJSON(), 'shape' => Square::geoJson(800, east: 5000)])
        ->assertSessionHasErrors('shape');
});

it('deletes a building, but not while it has rooms', function () {
    $room = Room::factory()->for($this->building)->create();

    $this->delete("/map/buildings/{$this->building->id}")
        ->assertSessionHasErrors(['building' => 'Masih ada 1 ruang di gedung ini. Pindahkan atau hapus ruangnya dulu.']);
    expect($this->building->fresh())->not->toBeNull();

    $room->delete();
    $this->delete("/map/buildings/{$this->building->id}")->assertRedirect('/map/contoh')->assertSessionHasNoErrors();
    expect($this->building->fresh())->toBeNull()
        ->and(Activity::sole())->event->toBe('deleted')->getProperty('name')->toBe('Gedung Satu');
});

it('deletes a zone, but not the last one', function () {
    $other = Zone::factory()->for($this->campus)->create(['shape' => Square::shape(400)]);
    $this->building->update(['zone_id' => $this->zone->id]);

    $this->delete("/map/zones/{$this->zone->id}")->assertRedirect('/map/contoh')->assertSessionHasNoErrors();
    expect($this->building->fresh()->zone_id)->toBe($other->id);

    $this->delete("/map/zones/{$other->id}")
        ->assertSessionHasErrors(['zone' => 'Setiap kampus butuh minimal satu zona.']);
});

it('does not bring back places from OpenStreetMap that someone deleted', function () {
    $this->artisan('lintas:seed', ['--no-invented' => true])->assertSuccessful();
    $total = Building::count();
    $building = Building::firstWhere('code', 'GWW');
    $zone = Zone::firstWhere('code', 'GWW');

    $this->delete("/map/buildings/{$building->id}")->assertSessionHasNoErrors();
    $this->delete("/map/zones/{$zone->id}")->assertSessionHasNoErrors();

    $this->artisan('lintas:seed', ['--no-invented' => true])->assertSuccessful();
    expect(Building::count())->toBe($total - 1)->and(Zone::where('code', 'GWW')->exists())->toBeFalse();

    $this->artisan('lintas:seed', ['--no-invented' => true, '--reset-shapes' => true])->assertSuccessful();
    expect(Building::count())->toBe($total)->and(Zone::where('code', 'GWW')->exists())->toBeTrue();
});
