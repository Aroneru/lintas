<?php

use App\Academic\Models\Room;
use Spatie\Activitylog\Models\Activity;

it('loads 60 invented rooms in 15 buildings, all marked as invented', function () {
    $this->artisan('lintas:seed')->assertSuccessful()->expectsOutputToContain('Added 60 invented rooms');

    expect(Room::count())->toBe(60)
        ->and(Room::where('synthetic', true)->where('code', 'like', 'SIN-%')->where('note', 'like', 'DATA SINTETIS%')->count())->toBe(60)
        ->and(Room::distinct()->count('building_id'))->toBe(15)
        ->and(Activity::count())->toBe(0);

    Room::firstWhere('code', 'SIN-CLB-A1.01')->update(['capacity' => 1]);
    $this->artisan('lintas:seed')->assertSuccessful()->expectsOutputToContain('Added 0 invented rooms');
    expect(Room::firstWhere('code', 'SIN-CLB-A1.01')->capacity)->toBe(1);

    $real = Room::factory()->create();
    $this->artisan('lintas:seed', ['--no-invented' => true])->assertSuccessful()->expectsOutputToContain('Removed 60 invented rooms');
    expect(Room::pluck('id')->all())->toBe([$real->id]);
});
