<?php

declare(strict_types=1);

namespace App\Application\StopSharing;

use App\Application\StopSharing\Component\TurnOff;
use App\Application\StopSharing\Data\TripToHide;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: only the owner sees the trip again. Shared once more, it gets another address. */
final readonly class StopSharing
{
    /** @return Pipeline<TripToHide, Trip, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TripToHide::class, 'Stop sharing')
            ->pipe(TurnOff::class);
    }
}
