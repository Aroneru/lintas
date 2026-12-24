<?php

namespace App\Console\Commands;

use App\Academic\Import\LoadSyntheticRooms;
use App\Academic\Import\LoadTerms;
use App\Gis\Import\LoadPlaces;
use App\Travel\Import\RouteFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('lintas:seed
    {--reset-shapes : Also replace shapes that people corrected, and bring back places they deleted}
    {--no-rooms : Leave out the invented rooms, and remove them if they are there}')]
#[Description('Load campuses, zones, buildings, gates, routes, semesters and invented rooms from data/seed')]
class LoadSeedData extends Command
{
    public function handle(LoadPlaces $loadPlaces, RouteFiles $routeFiles, LoadTerms $loadTerms, LoadSyntheticRooms $syntheticRooms): int
    {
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

        if ($this->option('no-rooms')) {
            $this->info("Removed {$syntheticRooms->remove()} invented rooms.");
        } else {
            $this->info("Added {$syntheticRooms->handle(base_path('data/seed/rooms_synthetic.csv'))} invented rooms.");
        }

        return self::SUCCESS;
    }
}
