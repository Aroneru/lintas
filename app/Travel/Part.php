<?php

namespace App\Travel;

use App\Travel\Enums\PartKind;

final readonly class Part
{
    /**
     * @param  string|null  $to  The pick-up point where it ends, or null for the building
     */
    public function __construct(public PartKind $kind, public int $minutes, public ?string $to = null) {}
}
