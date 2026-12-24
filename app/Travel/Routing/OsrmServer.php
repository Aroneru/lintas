<?php

namespace App\Travel\Routing;

use Closure;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * OSRM in Docker. It only runs while routes are calculated.
 */
class OsrmServer
{
    /**
     * @param  string  $roads  Path of the map, made by data/tools/build_roads.py
     * @param  array{walk: int, ride: int}  $ports
     * @param  string  $project  Docker keeps projects with different names apart
     */
    public function __construct(
        private string $roads,
        private array $ports,
        private string $project = 'lintas',
    ) {}

    /**
     * Starts OSRM, does some work with it, and stops it again. The first time,
     * Docker has to download it (about 250 MB).
     *
     * @template T
     *
     * @param  string  $campuses  The outlines of all campuses as GeoJSON. Private roads are open there
     * @param  Closure(Osrm): T  $work
     * @param  (Closure(string): mixed)|null  $progress  Gets what Docker has to say
     * @return T
     */
    public function run(string $campuses, Closure $work, ?Closure $progress = null): mixed
    {
        $outlines = storage_path("app/private/osrm/{$this->project}.geojson");
        File::ensureDirectoryExists(dirname($outlines));
        File::put($outlines, $campuses);

        $compose = fn (array $command): ProcessResult => Process::path(base_path())
            ->timeout(1800)
            ->env([
                'OSRM_CAMPUSES' => $outlines,
                'OSRM_ROADS' => $this->roads,
                'OSRM_WALK_PORT' => (string) $this->ports['walk'],
                'OSRM_RIDE_PORT' => (string) $this->ports['ride'],
            ])
            ->run(
                ['docker', 'compose', '--project-name', $this->project, '--profile', 'routing', ...$command, 'osrm'],
                fn (string $type, string $text) => $progress && $progress($text),
            );

        try {
            // Always a new container, so old data can't answer.
            $started = $compose(['up', '--detach', '--force-recreate', '--wait']);

            if ($started->failed()) {
                throw new RuntimeException(implode("\n", [
                    "OSRM didn't start. Is Docker running?",
                    trim($started->errorOutput()),
                    trim($compose(['logs', '--no-log-prefix', '--tail', '20'])->output()),
                ]));
            }

            return $work(new Osrm($this->ports));
        } finally {
            $compose(['rm', '--force', '--stop']);
        }
    }
}
