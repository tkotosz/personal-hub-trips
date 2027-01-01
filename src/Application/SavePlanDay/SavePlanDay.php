<?php

declare(strict_types=1);

namespace App\Application\SavePlanDay;

use App\Application\SavePlanDay\Component\SaveIt;
use App\Application\SavePlanDay\Data\DayToSave;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: what is planned for a day is as given from now on, all of it. */
final readonly class SavePlanDay
{
    /** @return Pipeline<DayToSave, Trip, PlanMistakes|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DayToSave::class, 'Save plan day')
            ->pipe(SaveIt::class);
    }
}
