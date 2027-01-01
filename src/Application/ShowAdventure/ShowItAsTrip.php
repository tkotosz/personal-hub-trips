<?php

declare(strict_types=1);

namespace App\Application\ShowAdventure;

use App\Application\ShowAdventure\Data\AdventureQuery;
use App\Application\ShowTrip\Data\TripQuery;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** The page of a trip; a trail is not taken. */
final readonly class ShowItAsTrip
{
    /** @return Pipeline<AdventureQuery, ShownTrip, NotAccepted|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureQuery::class, 'Show it as a trip')
            ->pipe(static fn (AdventureQuery $query): TripQuery|NotAccepted => $query->adventure->isTrail
                ? new NotAccepted('a trail')
                : new TripQuery($query->adventure->asString(), $query->photosSeen))
            ->pipe(ShowTrip::class);
    }
}
