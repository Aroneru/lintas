<?php

namespace App\Academic;

use App\Academic\Models\Facility;
use Illuminate\Support\Str;

/**
 * Writes facilities like the ones that are known, so "ac" is AC.
 */
final class FacilityNames
{
    /** @var list<string> Nobody used these before, so they may be spelling mistakes */
    public private(set) array $new = [];

    /** @var array<array-key, string> How each is spelled, by its name in lowercase */
    private array $known;

    public function __construct()
    {
        $this->known = Facility::pluck('name')->keyBy(fn (string $name): string => Str::lower($name))->all();
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    public function spelled(array $names): array
    {
        return array_map(function (string $name): string {
            $key = Str::lower($name);

            if (! isset($this->known[$key])) {
                $this->known[$key] = $name;
                $this->new[] = $name;
            }

            return $this->known[$key];
        }, $names);
    }
}
