<?php

declare(strict_types=1);

namespace App\Application\CreateTrip;

use App\Application\CreateTrip\Component\MakeTrip;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Domain\InvalidValue;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a new trip, from a name and two days. */
final readonly class CreateTrip
{
    /** @return Pipeline<TripToCreate, Trip, InvalidValue|PlanMistakes|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TripToCreate::class, 'Create trip')
            ->pipe(MakeTrip::class);
    }
}
