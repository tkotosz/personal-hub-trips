<?php

declare(strict_types=1);

namespace App\Application\RenewSiteLakes;

use App\Application\RenewCopy\Error\NothingToRenew;
use App\Application\RenewSiteLakes\Component\AskWhenDue;
use App\Application\RenewSiteLakes\Component\PublishList;
use App\Application\RenewSiteLakes\Data\NextSiteLakes;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowLakes\ShowLakes;
use App\Domain\NoSuchLake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: the list of the lakes on the owner's site is made anew: after a change of the owner's, and once an hour
 * for what nobody tells this service, such as a new ride or one that is kept off the site since.
 */
final readonly class RenewSiteLakes
{
    /** @return Pipeline<NextSiteLakes, ShownLakes, NothingToRenew|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NextSiteLakes::class, 'Renew site lakes')
            ->pipe(AskWhenDue::class)
            ->pipe(ShowLakes::class)
            ->tee(PublishList::class);
    }
}
