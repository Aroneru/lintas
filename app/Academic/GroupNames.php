<?php

namespace App\Academic;

use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\Support\SimilarNames;
use Closure;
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

    /** Those of a semester, in the order that people see them in. */
    public static function known(Term $term): self
    {
        return new self(StudentGroup::where('term_id', $term->id)->orderBy('semester')->orderBy('name')->get());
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

    /**
     * As people write it in a form: "TPL A, semester 3", or only "TPL A".
     *
     * @return list<StudentGroup> More than one if several years have this name
     */
    public function named(string $text): array
    {
        $text = Str::upper($text);
        $named = fn (Closure $name): array => array_values(array_filter($this->groups, fn (StudentGroup $group): bool => Str::upper($name($group)) === $text));

        return $named(fn (StudentGroup $group): string => $group->label()) ?: $named(fn (StudentGroup $group): string => $group->name);
    }

    /** The group that people probably mean with a name that nobody has. */
    public function similar(string $text): ?StudentGroup
    {
        $similar = new SimilarNames([
            ...array_map(fn (StudentGroup $group): string => $group->name, $this->all()),
            ...array_map(fn (StudentGroup $group): string => $group->label(), $this->all()),
        ])->find($text);

        return $similar === null ? null : $this->named($similar)[0];
    }

    /**
     * The group with the longest name that the name of this one starts with.
     * Never one that someone put inside this group.
     */
    public function parent(StudentGroup $group): ?StudentGroup
    {
        $words = explode(' ', $group->name);

        while (count($words) > 1) {
            array_pop($words);
            $parent = $this->find($group->semester, implode(' ', $words));

            if ($parent !== null && ! $this->isWithin($parent, $group)) {
                return $parent;
            }
        }

        return null;
    }

    /** Whether a group is this other one, or a part of it. */
    public function isWithin(StudentGroup $group, StudentGroup $other): bool
    {
        for ($current = $group; $current !== null; $current = $this->numbered($current->parent_id)) {
            if ($current === $other || ($current->exists && $current->is($other))) {
                return true;
            }
        }

        return false;
    }

    private function numbered(?int $id): ?StudentGroup
    {
        return $id === null ? null : array_find($this->groups, fn (StudentGroup $group): bool => $group->id === $id);
    }

    private static function key(?int $semester, string $name): string
    {
        return $semester.' '.Str::upper($name);
    }
}
