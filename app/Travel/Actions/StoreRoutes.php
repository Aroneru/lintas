<?php

namespace App\Travel\Actions;

use App\Support\Bulk;
use App\Travel\Models\TravelPoint;
use App\Travel\Models\TravelRoute;
use Illuminate\Support\Facades\DB;

/**
 * Replaces all routes at once, so nobody ever sees half of them.
 */
class StoreRoutes
{
    /**
     * @param  iterable<TravelPoint>  $points
     * @param  iterable<TravelRoute>  $routes
     */
    public function handle(iterable $points, iterable $routes): void
    {
        DB::transaction(function () use ($points, $routes): void {
            TravelRoute::query()->delete();
            TravelPoint::query()->delete();

            foreach ($points as $point) {
                $point->save();
            }
            Bulk::save(iterator_to_array($routes, preserve_keys: false));
        });
    }
}
