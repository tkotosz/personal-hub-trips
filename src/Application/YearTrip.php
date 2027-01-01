<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\AdventureState;
use App\Domain\Name;
use App\Domain\Plan\PlannedTrip;

final readonly class YearTrip
{
    /** @param ?Name $trail null when it is on none, or that one is gone */
    public function __construct(public PlannedTrip $trip, public AdventureState $state, public ?Name $trail)
    {
    }
}
