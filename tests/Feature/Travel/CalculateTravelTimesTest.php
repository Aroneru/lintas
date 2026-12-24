<?php

use App\Gis\Models\Campus;
use App\Gis\Models\Zone;
use App\Travel\Models\TravelRoute;
use Database\Factories\Square;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\Feature\Travel\InventedOsrm;

beforeEach(function () {
    $campus = Campus::factory()->create(['code' => 'dramaga']);
    $this->from = Zone::factory()->for($campus)->create(['shape' => Square::shape(100)]);
    $this->to = Zone::factory()->for($campus)->create(['shape' => Square::shape(100, 400)]);
    $this->osrm = InventedOsrm::fake();
});

/** Whether Docker was asked for something, such as "up". */
function askedDocker(string $command): Closure
{
    return fn (PendingProcess $process): bool => in_array($command, (array) $process->command, true)
        && in_array('osrm', (array) $process->command, true);
}

it('starts OSRM with the outlines of the campuses, stores the routes and stops it', function () {
    Process::fake();

    $this->artisan('lintas:travel-times')->assertSuccessful();

    expect(TravelRoute::count())->toBe(2);
    Process::assertRan(function (PendingProcess $process): bool {
        $outlines = json_decode(File::get($process->environment['OSRM_CAMPUSES']), true);

        return askedDocker('up')($process) && $outlines['features'][0]['geometry']['type'] === 'MultiPolygon';
    });
    Process::assertRan(askedDocker('rm'));
});

it('says what to do when Docker is not running, and keeps the routes', function () {
    TravelRoute::create(['from_zone_id' => $this->from->id, 'to_zone_id' => $this->to->id, 'network' => 'walk', 'steps' => [], 'lines' => []]);
    Process::fake(fn (PendingProcess $process) => askedDocker('up')($process)
        ? Process::result(errorOutput: 'Cannot connect to the Docker daemon', exitCode: 1)
        : Process::result());

    $this->artisan('lintas:travel-times')
        ->expectsOutputToContain('Is Docker running?')
        ->expectsOutputToContain('Cannot connect to the Docker daemon')
        ->assertFailed();

    expect(TravelRoute::count())->toBe(1);
    Process::assertRan(askedDocker('rm'));
});

it('also stops OSRM when it breaks halfway', function () {
    Process::fake();
    $this->osrm->breaksHalfway = true;

    expect(fn () => $this->artisan('lintas:travel-times')->run())->toThrow(Exception::class);

    expect(TravelRoute::count())->toBe(0);
    Process::assertRan(askedDocker('rm'));
});
