<?php

declare(strict_types=1);

namespace App\Application\RemoveTrip;

use App\Application\RemoveTrip\Component\ForgetTrip;
use App\Application\RemoveTrip\Data\RemovedTrip;
use App\Application\RemoveTrip\Data\TripToRemove;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a trip goes with all that was written about it. Its activities and photos stay where they are. */
final readonly class RemoveTrip
{
    /** @return Pipeline<TripToRemove, RemovedTrip, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TripToRemove::class, 'Remove trip')
            ->pipe(ForgetTrip::class);
    }
}
