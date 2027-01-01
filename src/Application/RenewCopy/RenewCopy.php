<?php

declare(strict_types=1);

namespace App\Application\RenewCopy;

use App\Application\PublishCopy;
use App\Application\RenewCopy\Component\AskForClips;
use App\Application\RenewCopy\Component\FindNext;
use App\Application\RenewCopy\Component\FollowRides;
use App\Application\RenewCopy\Data\NextCopy;
use App\Application\RenewCopy\Data\NotMade;
use App\Application\RenewCopy\Data\RenewedCopy;
use App\Application\RenewCopy\Error\NothingToRenew;
use App\Application\ShowAdventure\Data\AdventureQuery;
use App\Application\ShowAdventure\ShowAdventure;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\AdventureId;
use App\Domain\NoSuchLake;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: what guests of a shared trip see, or visitors of the owner's site, is made anew: after a change of the
 * owner's, and once an hour for what nobody tells this service: another name of an activity, a day whose time to appear
 * has come. A page of the site waits only two minutes while a large picture of it is still being made. Clips its videos
 * still need are asked for then.
 */
final readonly class RenewCopy
{
    /** @return Pipeline<NextCopy, ShownTrip|ShownTrail|ShownLake, NothingToRenew|NoSuchTrip|NoSuchTrail|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NextCopy::class, 'Renew copy')
            ->pipe(FindNext::class)
            ->pipe(Pipeline::all([
                'adventure' => Pipeline::for(AdventureId::class),
                'made' => Pipeline::for(AdventureId::class, 'Its copy')
                    ->pipe(static fn (AdventureId $next): AdventureQuery => new AdventureQuery($next))
                    ->pipe(ShowAdventure::class)
                    ->tee(PublishCopy::class)
                    ->pipeError(static fn (BrokenPipe $why): NotMade => new NotMade($why)),
            ], into: RenewedCopy::class))
            ->pipe(FollowRides::class)
            // last: the copy does not wait for them
            ->tee(AskForClips::class);
    }
}
