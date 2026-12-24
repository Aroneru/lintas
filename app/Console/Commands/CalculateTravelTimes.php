<?php

namespace App\Console\Commands;

use App\Gis\MapData;
use App\Travel\Actions\CalculateRoutes;
use App\Travel\Import\RouteFiles;
use App\Travel\Models\TravelRoute;
use App\Travel\PickupPoint;
use App\Travel\Routing\Osrm;
use App\Travel\Routing\OsrmFailed;
use App\Travel\Routing\OsrmServer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('lintas:travel-times
    {--export : Also write the routes to data/seed/osm, where lintas:seed finds them}')]
#[Description('Calculate the routes between all zones with OSRM, which needs Docker')]
class CalculateTravelTimes extends Command
{
    public function handle(MapData $map, CalculateRoutes $calculateRoutes, RouteFiles $routeFiles): int
    {
        $server = new OsrmServer(base_path('data/seed/osm/roads.osm.gz'), config('lintas.osrm.ports'));
        $pickupPoints = PickupPoint::read(base_path('data/seed/pickup_points.csv'));

        $this->info('Starting OSRM in Docker. The first time, that downloads about 250 MB.');

        try {
            $server->run(
                $map->outlines(),
                fn (Osrm $osrm) => $calculateRoutes->handle($osrm, $pickupPoints),
                fn (string $text) => $this->output->write($text),
            );
        } catch (OsrmFailed $problem) {
            $this->fail($problem->getMessage());
        }

        $this->info('Stored '.TravelRoute::count().' routes.');

        if ($this->option('export')) {
            $routeFiles->save(base_path('data/seed'));
            $this->info('Wrote them to data/seed/osm too.');
        }

        return self::SUCCESS;
    }
}
