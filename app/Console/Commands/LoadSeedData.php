<?php

namespace App\Console\Commands;

use App\Gis\Import\LoadPlaces;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lintas:seed
    {--reset-shapes : Also replace shapes that people drew or corrected}')]
#[Description('Load the campuses, zones, buildings and gates from data/seed')]
class LoadSeedData extends Command
{
    public function handle(LoadPlaces $loadPlaces): int
    {
        $report = $loadPlaces->handle(base_path('data/seed'), (bool) $this->option('reset-shapes'));

        $rows = [];
        foreach ($report->tables as $table => $counts) {
            $rows[] = [$table, ...array_values($counts)];
        }
        $this->table(['', 'New', 'Changed', 'The same'], $rows);

        return self::SUCCESS;
    }
}
