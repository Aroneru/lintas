<?php

namespace App\ChangeLog;

/**
 * Something whose changes are kept in the change log.
 */
interface Recorded
{
    /**
     * The relations that recordedValues() looks at. The log loads them again
     * before and after a change, for all subjects together.
     *
     * @return list<string>
     */
    public function recordedRelations(): array;

    /**
     * The current values worth keeping. Names, emails and other personal data
     * of people don't belong in here.
     *
     * @return array<string, mixed>
     */
    public function recordedValues(): array;

    /**
     * How to recognise it in the log after it is gone, or null if that would
     * be personal data.
     */
    public function recordedName(): ?string;
}
