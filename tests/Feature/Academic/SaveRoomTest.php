<?php

use App\Academic\Actions\SaveRoom;
use App\Academic\Enums\RoomStatus;
use App\Academic\Enums\RoomType;
use App\Academic\Enums\StepFree;
use App\Academic\Models\Facility;
use App\Academic\Models\Room;
use App\Academic\RoomData;
use App\Gis\Models\Building;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->building = Building::factory()->create(['name' => 'Common Class Room']);
});

/** @param  array<string, mixed>  $values */
function roomData(array $values = []): RoomData
{
    return new RoomData(...[
        'code' => 'CCR 1.05',
        'buildingId' => test()->building->id,
        'floor' => 1,
        'capacity' => 120,
        'type' => RoomType::Classroom,
        ...$values,
    ]);
}

/** @param  array<string, mixed>  $values */
function saveRoom(array $values = [], ?Room $room = null): Room
{
    return app(SaveRoom::class)->handle(roomData($values), $room);
}

it('saves a room with its facilities and other codes, and writes that down', function () {
    $room = saveRoom(['facilities' => ['proyektor', 'AC'], 'aliases' => ['ICCR105'], 'stepFree' => StepFree::Yes, 'note' => 'Kunci di Pak Contoh']);

    expect($room->fresh())
        ->code->toBe('CCR 1.05')
        ->status->toBe(RoomStatus::Active)
        ->synthetic->toBeFalse()
        ->facilities->pluck('name')->all()->toBe(['AC', 'proyektor'])
        ->aliases->pluck('code')->all()->toBe(['ICCR105']);

    $entry = Activity::sole();
    expect($entry->event)->toBe('created')
        ->and($entry->properties['name'])->toBe('CCR 1.05')
        ->and($entry->attribute_changes['attributes'])->toMatchArray([
            'building' => 'Common Class Room',
            'capacity' => 120,
            'facilities' => ['AC', 'proyektor'],
            'aliases' => ['ICCR105'],
        ])
        ->and(json_encode($entry->toArray()))->not->toContain('Contoh');
});

it('records only what changed, also when facilities and codes change together', function () {
    $room = saveRoom(['facilities' => ['AC'], 'aliases' => ['ICCR105']]);
    $version = $room->updated_at;
    $this->travel(1)->minutes();

    saveRoom(['facilities' => ['AC', 'proyektor'], 'aliases' => ['CCR105']], $room);

    expect(Activity::latest('id')->first()->attribute_changes->toArray())->toEqual([
        'old' => ['facilities' => ['AC'], 'aliases' => ['ICCR105']],
        'attributes' => ['facilities' => ['AC', 'proyektor'], 'aliases' => ['CCR105']],
    ])->and($room->fresh()->updated_at->greaterThan($version))->toBeTrue();

    $this->travel(1)->minutes();
    $version = $room->fresh()->updated_at;
    saveRoom(['facilities' => ['proyektor', 'AC'], 'aliases' => ['CCR105']], $room->fresh());
    expect(Activity::count())->toBe(2)
        ->and($room->fresh()->updated_at->equalTo($version))->toBeTrue();
});

it('refuses a code that is in use, whatever the capitals', function (array $values, string $field) {
    saveRoom(['code' => 'CB 3', 'aliases' => ['LAB-CB-03']]);

    try {
        saveRoom($values);
        $this->fail('The room was saved.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKeys([$field])
            ->and($exception->errors()[$field][0])->toContain('CB 3');
    }

    expect(Room::count())->toBe(1);
})->with([
    'the code of another room' => [['code' => 'cb 3'], 'code'],
    'another code of another room' => [['code' => 'lab-cb-03'], 'code'],
    'another code that is the code of another room' => [['aliases' => ['Cb 3']], 'aliases'],
    'another code that another room also has' => [['aliases' => ['Lab-CB-03']], 'aliases'],
]);

it('lets a room keep its own codes, and swaps them when asked', function () {
    $room = saveRoom(['code' => 'CB 3', 'aliases' => ['LAB-CB-03']]);

    saveRoom(['code' => 'LAB-CB-03', 'aliases' => ['CB 3', 'cb 3', 'LAB-CB-03']], $room);

    expect($room->fresh()->code)->toBe('LAB-CB-03')
        ->and($room->aliases()->pluck('code')->all())->toBe(['CB 3']);
});

it('knows a facility whatever the capitals', function () {
    saveRoom(['facilities' => ['Proyektor']]);
    saveRoom(['code' => 'CCR 1.06', 'facilities' => ['proyektor', 'PROYEKTOR']]);

    expect(Facility::count())->toBe(1);
});

it('keeps the prefix of invented rooms for invented rooms', function () {
    expect(fn () => saveRoom(['code' => 'sin-CLB-A1.01']))->toThrow(ValidationException::class);

    $synthetic = saveRoom(['code' => 'SIN-CLB-A1.01'], new Room(['synthetic' => true]));
    saveRoom(['code' => 'SIN-CLB-A1.01', 'capacity' => 50], $synthetic);

    expect($synthetic->fresh())->capacity->toBe(50)->synthetic->toBeTrue();
});

it('saves many rooms with about as many queries as one', function () {
    $save = function (int $count): int {
        $changes = array_map(fn (int $number): array => [
            roomData(['code' => "R{$count}-{$number}", 'facilities' => ['AC', 'proyektor'], 'aliases' => ["A{$count}-{$number}"]]),
            new Room,
        ], range(1, $count));
        app(SaveRoom::class)->all($changes);

        // And again, now that they exist.
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(SaveRoom::class)->all(array_map(fn (array $change): array => [
            roomData(['code' => $change[0]->code, 'capacity' => 50, 'facilities' => ['AC']]),
            $change[1],
        ], $changes));

        return count(DB::getQueryLog());
    };

    $one = $save(1);
    expect($save(50))->toBe($one)
        ->and(Room::where('capacity', 50)->count())->toBe(51)
        ->and(Activity::where('event', 'updated')->count())->toBe(51)
        ->and(Activity::latest('id')->first()->attribute_changes['attributes'])->toEqual(['capacity' => 50, 'facilities' => ['AC'], 'aliases' => []]);
});

it('saves all rooms or none of them', function () {
    saveRoom(['code' => 'CB 3']);

    expect(fn () => app(SaveRoom::class)->all([
        [roomData(['code' => 'CB 4']), new Room],
        [roomData(['code' => 'cb 3']), new Room],
    ]))->toThrow(ValidationException::class);

    expect(Room::pluck('code')->all())->toBe(['CB 3'])
        ->and(Activity::count())->toBe(1);
});

it('is backed by rules in the database', function (Closure $mistake, string $rule) {
    $room = saveRoom();

    expect(fn () => DB::transaction(fn () => $mistake($room)))->toThrow(QueryException::class, $rule);
})->with([
    'two rooms with one code' => [fn (Room $room) => Room::factory()->for($room->building)->create(['code' => 'ccr 1.05']), 'rooms_code_unique'],
    'a building that still has rooms' => [fn (Room $room) => $room->building->delete(), 'rooms_building_id_foreign'],
    'a block that ends before it starts' => [fn (Room $room) => $room->blocks()->create(['starts_at' => '2026-12-20 10:00', 'ends_at' => '2026-12-20 09:00', 'reason' => 'x']), 'room_blocks_end_after_start'],
    'a room without seats' => [fn (Room $room) => $room->update(['capacity' => 0]), 'rooms_capacity_positive'],
]);
