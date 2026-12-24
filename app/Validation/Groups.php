<?php

namespace App\Validation;

/**
 * Groups of students, and the smaller groups that they consist of. A class
 * for "TPL A" is also a class for "TPL A P1" and "TPL A P2".
 */
final readonly class Groups
{
    /** @var array<int, list<int>> */
    private array $parts;

    /**
     * @param  array<int, int|null>  $parents  The group that each one is a part of
     */
    public function __construct(private array $parents)
    {
        $children = [];
        foreach ($parents as $group => $parent) {
            if ($parent !== null) {
                $children[$parent][] = $group;
            }
        }

        $parts = [];
        foreach (array_keys($parents) as $group) {
            $parts[$group] = $this->smallest($group, $children);
        }
        $this->parts = $parts;
    }

    /**
     * The smallest groups that these consist of. Together they are everyone.
     *
     * @param  list<int>  $groups
     * @return list<int>
     */
    public function parts(array $groups): array
    {
        return array_values(array_unique(array_merge(...array_map(fn (int $group): array => $this->parts[$group], $groups))));
    }

    /**
     * The other way around: these groups, or the group that they all are
     * together.
     *
     * @param  list<int>  $parts
     * @return list<int>
     */
    public function together(array $parts): array
    {
        $groups = [];
        foreach ($parts as $group) {
            $parent = $this->parents[$group];
            while ($parent !== null && array_diff($this->parts[$parent], $parts) === []) {
                $group = $parent;
                $parent = $this->parents[$group];
            }
            $groups[] = $group;
        }

        $groups = array_unique($groups);
        sort($groups);

        return $groups;
    }

    /**
     * Two practical groups are the whole class. If only one is known, there
     * are students outside it, and the class itself stands for them.
     *
     * @param  array<int, list<int>>  $children
     * @return list<int>
     */
    private function smallest(int $group, array $children): array
    {
        $within = $children[$group] ?? [];
        $parts = array_merge(...array_map(fn (int $child): array => $this->smallest($child, $children), $within));

        return count($within) < 2 ? [$group, ...$parts] : $parts;
    }
}
