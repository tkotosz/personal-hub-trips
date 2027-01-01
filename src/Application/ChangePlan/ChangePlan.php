<?php

declare(strict_types=1);

namespace App\Application\ChangePlan;

use App\Application\ChangePlan\Component\ApplyChange;
use App\Application\ChangePlan\Data\PlanChange;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner, or Claude for them, changes what is planned for a trip as a whole. */
final readonly class ChangePlan
{
    /** @return Pipeline<PlanChange, Trip, PlanMistakes|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlanChange::class, 'Change plan')
            ->pipe(ApplyChange::class);
    }
}
