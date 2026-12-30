<?php

declare(strict_types=1);

namespace App\Application\ShareTrip;

use App\Application\PublishCopy;
use App\Application\ShareTrip\Component\TurnOn;
use App\Application\ShareTrip\Data\TripToShare;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: everyone with its address can see the trip from now on. Of a trip that is shared already, what they see
 * changes and the address stays.
 */
final readonly class ShareTrip
{
    /** @return Pipeline<TripToShare, ShownTrip, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TripToShare::class, 'Share trip')
            ->pipe(TurnOn::class)
            ->pipe(ShowTrip::class)
            ->pipe(PublishCopy::class);
    }
}
