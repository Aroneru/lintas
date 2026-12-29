<?php

namespace App\Academic;

use App\Academic\Models\StudentGroup;
use Illuminate\Support\Str;

/**
 * The groups of one term by their names. At IPB, the names also say what
 * belongs together: "TPL A P1" and "TPL A P2" are the practical groups of the
 * class "TPL A".
 */
final class GroupNames
{
    /** @var array<string, StudentGroup> */
    private array $groups = [];

    /** @param  iterable<StudentGroup>  $groups */
    public function __construct(iterable $groups = [])
    {
        foreach ($groups as $group) {
            $this->add($group);
        }
    }

    public function add(StudentGroup $group): void
    {
        $this->groups[self::key($group->semester, $group->name)] = $group;
    }

    /** @return list<StudentGroup> */
    public function all(): array
    {
        return array_values($this->groups);
    }

    /** "tpl a" is the same as "TPL A", but each year has a "TPL A" of its own. */
    public function find(?int $semester, string $name): ?StudentGroup
    {
        return $this->groups[self::key($semester, $name)] ?? null;
    }

    /** The group with the longest name that the name of this one starts with. */
    public function parent(StudentGroup $group): ?StudentGroup
    {
        $words = explode(' ', $group->name);

        while (count($words) > 1) {
            array_pop($words);
            $parent = $this->find($group->semester, implode(' ', $words));

            if ($parent !== null) {
                return $parent;
            }
        }

        return null;
    }

    private static function key(?int $semester, string $name): string
    {
        return $semester.' '.Str::upper($name);
    }
}
