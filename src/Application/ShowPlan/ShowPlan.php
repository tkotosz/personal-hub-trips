<?php

declare(strict_types=1);

namespace App\Application\ShowPlan;

use App\Application\ShowPlan\Component\FindIt;
use App\Application\ShowPlan\Data\PlanQuery;
use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner sees what is planned for a trip. */
final readonly class ShowPlan
{
    /** @return Pipeline<PlanQuery, ShownPlan, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlanQuery::class, 'Show plan')
            ->pipe(FindIt::class);
    }
}
