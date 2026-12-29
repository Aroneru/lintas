<?php

namespace App\Academic\Actions;

use App\Academic\GroupNames;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\ChangeLog\ChangeLog;
use App\Support\Bulk;

/**
 * Saves groups that are new or have another name. Their names say to which
 * class they belong, and which groups belong to them.
 */
class SaveGroups
{
    /**
     * @param  list<StudentGroup>  $groups
     */
    public function handle(Term $term, array $groups): void
    {
        $others = StudentGroup::where('term_id', $term->id)
            ->whereKeyNot(array_filter(array_map(fn (StudentGroup $group): mixed => $group->getKey(), $groups)))
            ->orderBy('id')->get()->all();
        Bulk::save($groups);

        $before = new GroupNames($others);
        $after = new GroupNames([...$others, ...$groups]);

        foreach ($groups as $group) {
            $group->parent_id = $after->parent($group)?->id;
        }
        Bulk::save(array_values(array_filter($groups, fn (StudentGroup $group): bool => $group->isDirty('parent_id'))));

        // Someone may have put a group in another place than its name says.
        // Such a group stays there.
        $moved = array_values(array_filter($others, fn (StudentGroup $group): bool => in_array($after->parent($group), $groups, true)
            && in_array($group->parent_id, [null, $before->parent($group)?->id], true)));

        ChangeLog::recordAll($moved, function () use ($moved, $after): void {
            foreach ($moved as $group) {
                $group->parent_id = $after->parent($group)?->id;
            }
            Bulk::save($moved);
        });
    }
}
