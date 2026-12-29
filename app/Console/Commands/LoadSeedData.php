<?php

namespace App\Console\Commands;

use App\Academic\Import\LoadSyntheticRooms;
use App\Academic\Import\LoadTerms;
use App\Academic\Models\Room;
use App\Gis\Import\LoadPlaces;
use App\Scheduling\Import\LoadSyntheticSchedule;
use App\Scheduling\Models\ClassSession;
use App\Travel\Import\RouteFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('lintas:seed
    {--reset-shapes : Also replace shapes that people corrected, and bring back places they deleted}
    {--no-invented : Leave out the invented rooms and schedule, and remove them if they are there}')]
#[Description('Load campuses, zones, buildings, gates, routes, semesters, invented rooms and an invented schedule from data/seed')]
class LoadSeedData extends Command
{
    public function handle(
        LoadPlaces $loadPlaces,
        RouteFiles $routeFiles,
        LoadTerms $loadTerms,
        LoadSyntheticRooms $syntheticRooms,
        LoadSyntheticSchedule $syntheticSchedule,
    ): int {
        $report = $loadPlaces->handle(base_path('data/seed'), (bool) $this->option('reset-shapes'));

        $rows = [];
        foreach ($report->tables as $table => $counts) {
            $rows[] = [$table, $counts['created'], $counts['updated'], $counts['unchanged']];
        }
        $this->table(['', 'New', 'Changed', 'The same'], $rows);

        $this->info($routeFiles->load(base_path('data/seed'))
            ? 'Loaded the routes between zones.'
            : 'The routes between zones are up to date.');

        $terms = $loadTerms->handle(base_path('data/seed'));
        $this->info("Added {$terms} ".Str::plural('semester', $terms).'.');

        if ($this->option('no-invented')) {
            $this->removeInvented($syntheticRooms, $syntheticSchedule);
        } else {
            $this->info("Added {$syntheticRooms->handle(base_path('data/seed/rooms_synthetic.csv'))} invented rooms.");
            $classes = $syntheticSchedule->handle(base_path('data/seed'));
            $this->info($classes === null
                ? 'The invented schedule is already there.'
                : "Added the invented schedule with {$classes} classes. The queue worker checks it.");
        }

        return self::SUCCESS;
    }

    private function removeInvented(LoadSyntheticRooms $rooms, LoadSyntheticSchedule $schedule): void
    {
        if ($schedule->remove()) {
            $this->info('Removed the invented schedule.');
        }

        // Someone may have planned a real class in an invented room.
        $inUse = array_map(intval(...), ClassSession::whereNotNull('room_id')->distinct()->pluck('room_id')->all());
        $removed = $rooms->remove($inUse);
        $left = Room::where('synthetic', true)->count();

        $this->info("Removed {$removed} invented rooms.".($left === 0 ? '' : ' '.$left.($left === 1 ? ' is' : ' are').' still in a schedule.'));
    }
}
