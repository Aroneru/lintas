<?php

namespace App\Scheduling;

use App\Academic\Models\StudentGroup;
use App\Scheduling\Models\ClassSession;
use App\Scheduling\Models\ScheduleRules;
use App\Travel\TravelMatrix;
use App\Validation\Facts;
use App\Validation\Session;
use Illuminate\Support\Collection;

/**
 * A schedule and everything that decides about it, at one moment.
 */
final readonly class AuditInput
{
    /**
     * @param  list<Session>  $sessions  What the validator sees of the classes
     * @param  Collection<int, ClassSession>  $classes  By id
     * @param  Collection<int, StudentGroup>  $groups  By id
     * @param  array<int, string>  $facilities  Names by id, in the order of the names
     */
    public function __construct(
        public Facts $facts,
        public array $sessions,
        public Collection $classes,
        public Collection $groups,
        public array $facilities,
        public ScheduleRules $rules,
        public TravelMatrix $travel,
    ) {}

    /**
     * Changes together with anything that could change the result. A note
     * about a room can't, so it doesn't make a result out of date.
     */
    public function version(): string
    {
        return md5(serialize([$this->facts, $this->sessions]));
    }
}
