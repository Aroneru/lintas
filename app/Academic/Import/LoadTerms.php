<?php

namespace App\Academic\Import;

use App\Academic\Models\Term;
use App\Support\Csv;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loads semesters from data/seed. One that is already there stays as it is,
 * because someone may have corrected its dates.
 */
class LoadTerms
{
    /**
     * @return int How many semesters were added
     */
    public function handle(string $folder): int
    {
        $holidays = collect(Csv::read("{$folder}/holidays.csv"))->groupBy('term');

        return DB::transaction(function () use ($folder, $holidays): int {
            $added = 0;

            foreach (Csv::read("{$folder}/terms.csv") as $row) {
                $term = Term::firstOrCreate(Arr::only($row, 'name'), Arr::only($row, Term::DATES));

                if ($term->wasRecentlyCreated) {
                    $added++;
                    $term->holidays()->createMany($holidays->get($row['name'], new Collection)->map(fn (array $holiday): array => [
                        'date' => $holiday['date'],
                        'name' => $holiday['name'],
                        'replaced_on' => $holiday['replaced_on'] ?: null,
                    ]));
                }
            }

            return $added;
        });
    }
}
