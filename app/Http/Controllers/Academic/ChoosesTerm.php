<?php

namespace App\Http\Controllers\Academic;

use App\Academic\Models\Term;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * For pages about one semester at a time.
 */
trait ChoosesTerm
{
    /**
     * All semesters with the newest first, and the one that someone chose. Or
     * the newest one, if they didn't.
     *
     * @return array{Collection<int, Term>, Term|null}
     */
    private function terms(Request $request): array
    {
        $terms = Term::orderByDesc('starts_on')->get(['id', 'name']);

        return [$terms, $terms->find($request->integer('term')) ?? $terms->first()];
    }
}
