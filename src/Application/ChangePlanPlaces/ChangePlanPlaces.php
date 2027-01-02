<?php

declare(strict_types=1);

namespace App\Application\ChangePlanPlaces;

use App\Application\ChangePlanPlaces\Component\ChangeThem;
use App\Application\ChangePlanPlaces\Data\PlacesToChange;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: places on a way of a planned day are added, changed or taken away, in its GPX file. */
final readonly class ChangePlanPlaces
{
    /** @return Pipeline<PlacesToChange, Trip, PlanMistakes|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PlacesToChange::class, 'Change plan places')
            ->pipe(ChangeThem::class);
    }
}
