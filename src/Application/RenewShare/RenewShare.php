<?php

declare(strict_types=1);

namespace App\Application\RenewShare;

use App\Application\PublishCopy;
use App\Application\RenewShare\Component\FindNext;
use App\Application\RenewShare\Data\NextShare;
use App\Application\RenewShare\Error\NothingToRenew;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: one copy is made anew, after a change of the owner's, and once an hour for what nobody tells this
 * service: another name of an activity, a large picture that was made since.
 */
final readonly class RenewShare
{
    /** @return Pipeline<NextShare, ShownTrip, NothingToRenew|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NextShare::class, 'Renew share')
            ->pipe(FindNext::class)
            ->pipe(ShowTrip::class)
            ->pipe(PublishCopy::class);
    }
}
