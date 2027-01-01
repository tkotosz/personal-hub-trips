<?php

declare(strict_types=1);

namespace App\Application\DrawPlanDay;

use App\Application\DrawPlanDay\Component\DrawIt;
use App\Application\DrawPlanDay\Data\DayToDraw;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the way of a day, or of one of its versions, comes from a GPX file. */
final readonly class DrawPlanDay
{
    /** @return Pipeline<DayToDraw, Trip, PlanMistakes|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(DayToDraw::class, 'Draw plan day')
            ->pipe(DrawIt::class);
    }
}
