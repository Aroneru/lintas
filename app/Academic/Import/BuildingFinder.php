<?php

namespace App\Academic\Import;

use App\Gis\Models\Building;
use App\Gis\Models\Campus;
use App\Support\Text;
use Illuminate\Support\Str;

/**
 * Finds the building that someone means with a name, a code or another name.
 */
final class BuildingFinder
{
    /** @var array<int, string> Short names of campuses by id */
    private array $campuses = [];

    /** @var array<array-key, int> Ids of campuses by everything they are called, in lowercase */
    private array $campusIds = [];

    /** @var array<int, list<Building>> By campus */
    private array $buildings = [];

    /** @var array<int, array<array-key, list<Building>>> By campus, and by everything they are called, in lowercase */
    private array $byText = [];

    public function __construct()
    {
        foreach (Campus::orderBy('sort_order')->get(['id', 'code', 'name']) as $campus) {
            $this->campuses[$campus->id] = $campus->shortName();

            foreach ([$campus->code, $campus->name, $campus->shortName()] as $text) {
                $this->campusIds[Str::lower($text)] = $campus->id;
            }
        }

        $buildings = Building::query()
            ->with(['campus:id,name', 'zone:id,code'])
            ->whereAny(['name', 'code'], '<>', '')
            ->orderBy('id')
            ->get(['id', 'campus_id', 'zone_id', 'name', 'code', 'other_names']);

        foreach ($buildings as $building) {
            $this->buildings[$building->campus_id][] = $building;

            $texts = [
                $building->name,
                $building->code,
                ...Text::split($building->other_names),
                $building->label('id'),
                $building->label('en'),
            ];
            foreach (array_unique(array_map(fn (?string $text): string => Str::lower(Text::clean($text)), $texts)) as $text) {
                $this->byText[$building->campus_id][$text][] = $building;
            }
        }
    }

    /** The id of a campus, or null if it isn't on the map. */
    public function campus(string $text): ?int
    {
        return $this->campusIds[Str::lower($text)] ?? null;
    }

    /** @return list<string> */
    public function campusNames(): array
    {
        return array_values($this->campuses);
    }

    /**
     * @return Building|string The building, or why it isn't clear which one it is
     */
    public function find(int $campusId, string $text): Building|string
    {
        $found = $text === '' ? [] : $this->byText[$campusId][Str::lower($text)] ?? [];

        if (count($found) === 1) {
            return $found[0];
        }

        $details = ['building' => $text, 'campus' => $this->campuses[$campusId]];

        if ($found !== []) {
            return __('import.building_repeated', [...$details, 'count' => count($found), 'options' => self::names($found)]);
        }

        $similar = array_filter(
            $this->buildings[$campusId] ?? [],
            fn (Building $building): bool => Str::contains("{$building->name} {$building->other_names}", $text, ignoreCase: true),
        );

        return $similar === []
            ? __('import.building_unknown', $details)
            : __('import.building_similar', [...$details, 'options' => self::names(array_slice($similar, 0, 3))]);
    }

    /**
     * @param  array<int, Building>  $buildings
     */
    private static function names(array $buildings): string
    {
        return implode(', ', array_map(fn (Building $building): string => "\"{$building->label()}\"", $buildings));
    }
}
