<?php

declare(strict_types=1);

namespace App\Application\ChoosePlanVersion;

use App\Application\ChoosePlanVersion\Component\ChooseIt;
use App\Application\ChoosePlanVersion\Data\VersionToChoose;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner chooses one of the ways a day can go. */
final readonly class ChoosePlanVersion
{
    /** @return Pipeline<VersionToChoose, Trip, PlanMistakes|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(VersionToChoose::class, 'Choose plan version')
            ->pipe(ChooseIt::class);
    }
}
