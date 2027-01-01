<?php

declare(strict_types=1);

namespace App\Application\ShowPlan\ReadModel;

use App\Application\YearTrip;
use App\Domain\Plan\TripPlan;

/** A trip with everything that is planned for it: an empty plan when nothing is. */
final readonly class ShownPlan
{
    public function __construct(public YearTrip $trip, public TripPlan $plan)
    {
    }
}
