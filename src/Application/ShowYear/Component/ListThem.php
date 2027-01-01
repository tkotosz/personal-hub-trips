<?php

declare(strict_types=1);

namespace App\Application\ShowYear\Component;

use App\Application\ShowYear\Data\YearQuery;
use App\Application\ShowYear\ReadModel\ShownYear;
use App\Application\YearTrips;
use App\Domain\Plan\TripPlans;

/** From what this service keeps: no other one is asked. */
final readonly class ListThem
{
    public function __construct(private TripPlans $plans, private YearTrips $trips)
    {
    }

    public function __invoke(YearQuery $query): ShownYear
    {
        return new ShownYear(
            $query->year,
            $this->plans->daysOffIn($query->year),
            $this->trips->of($this->plans->inYear($query->year)),
        );
    }
}
