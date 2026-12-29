<?php

namespace App\Academic\Actions;

use App\Academic\GroupNames;
use App\Academic\Models\StudentGroup;
use App\Academic\Models\Term;
use App\ChangeLog\ChangeLog;
use App\Support\Bulk;

/**
 * Saves new groups. Their names say to which class they belong, and which
 * groups belong to them.
 */
class AddGroups
{
    /**
     * @param  list<StudentGroup>  $new
     */
    public function handle(Term $term, array $new): void
    {
        $known = StudentGroup::where('term_id', $term->id)->orderBy('id')->get()->all();
        Bulk::save($new);

        $before = new GroupNames($known);
        $after = new GroupNames([...$known, ...$new]);

        foreach ($new as $group) {
            $group->parent_id = $after->parent($group)?->id;
        }
        Bulk::save(array_values(array_filter($new, fn (StudentGroup $group): bool => $group->parent_id !== null)));

        // Someone may have put a group in another place than its name says.
        // Such a group stays there.
        $moved = array_values(array_filter($known, fn (StudentGroup $group): bool => in_array($after->parent($group), $new, true)
            && in_array($group->parent_id, [null, $before->parent($group)?->id], true)));

        ChangeLog::recordAll($moved, function () use ($moved, $after): void {
            foreach ($moved as $group) {
                $group->parent_id = $after->parent($group)?->id;
            }
            Bulk::save($moved);
        });
    }
}
