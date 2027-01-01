<?php

declare(strict_types=1);

namespace App\Application\FillPlan\Data;

use App\Domain\Plan\TripPlan;
use App\Domain\Trip;

/** A trip as a document makes it. */
final readonly class FilledTrip
{
    public function __construct(public Trip $trip, public TripPlan $plan)
    {
    }
}
