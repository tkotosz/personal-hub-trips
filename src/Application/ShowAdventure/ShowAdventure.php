<?php

declare(strict_types=1);

namespace App\Application\ShowAdventure;

use App\Application\ShowAdventure\Data\AdventureQuery;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\NoSuchLake;
use App\Domain\NoSuchTrail;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NoneAccepted;
use Turnout\Pipeline\Pipeline;

/** The page of a trip, of a trail or of a lake, whichever it is. */
final readonly class ShowAdventure
{
    /** @return Pipeline<AdventureQuery, ShownTrip|ShownTrail|ShownLake, NoSuchTrip|NoSuchTrail|NoSuchLake|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureQuery::class, 'Show adventure')
            ->pipe(Pipeline::choose(ShowItAsTrip::class, ShowItAsTrail::class, ShowItAsLake::class))
            ->pipeError(static fn (NoneAccepted $neither): NoSuchTrip => new NoSuchTrip());
    }
}
