<?php

declare(strict_types=1);

namespace App\Application\ChangeTrip;

use App\Application\ChangeTrip\Component\ApplyChange;
use App\Application\ChangeTrip\Data\TripChange;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner changes the name, the days, the time zone, the text or the cover of a trip. */
final readonly class ChangeTrip
{
    /** @return Pipeline<TripChange, Trip, InvalidValue|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TripChange::class, 'Change trip')
            ->pipe(ApplyChange::class);
    }
}
