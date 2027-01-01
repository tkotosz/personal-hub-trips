<?php

declare(strict_types=1);

namespace App\Application\FillPlan;

use App\Application\FillPlan\Component\FillIt;
use App\Application\FillPlan\Data\PlanToFill;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a whole plan, from one document: of a new trip, or of one that is there. */
final readonly class FillPlan
{
    /** @return Pipeline<PlanToFill, Trip, PlanMistakes|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlanToFill::class, 'Fill plan')
            ->pipe(FillIt::class);
    }
}
