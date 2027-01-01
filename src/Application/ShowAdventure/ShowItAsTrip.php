<?php

declare(strict_types=1);

namespace App\Application\ShowAdventure;

use App\Application\ShowTrip\Data\TripQuery;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Domain\AdventureId;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** The page of a trip; a trail is not taken. */
final readonly class ShowItAsTrip
{
    /** @return Pipeline<AdventureId, ShownTrip, NotAccepted|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureId::class, 'Show it as a trip')
            ->pipe(static fn (AdventureId $adventure): TripQuery|NotAccepted => $adventure->isTrail
                ? new NotAccepted('a trail')
                : new TripQuery($adventure->asString()))
            ->pipe(ShowTrip::class);
    }
}
