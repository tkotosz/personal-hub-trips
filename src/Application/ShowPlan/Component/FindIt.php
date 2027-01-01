<?php

declare(strict_types=1);

namespace App\Application\ShowPlan\Component;

use App\Application\FindTrip;
use App\Application\ShowPlan\Data\PlanQuery;
use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Application\YearTrips;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Plan\TripPlans;

final readonly class FindIt
{
    public function __construct(private FindTrip $find, private TripPlans $plans, private YearTrips $trips)
    {
    }

    public function __invoke(PlanQuery $query): ShownPlan|NoSuchTrip
    {
        $trip = $this->find->by($query->trip);
        if ($trip instanceof NoSuchTrip) {
            return $trip;
        }
        $plan = $this->plans->planOf($trip->id);

        return new ShownPlan($this->trips->of([PlannedTrip::of($trip, $plan)])[0], $plan);
    }
}
