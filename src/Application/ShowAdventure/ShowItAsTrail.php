<?php

declare(strict_types=1);

namespace App\Application\ShowAdventure;

use App\Application\ShowTrail\Data\TrailQuery;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ShowTrail;
use App\Domain\AdventureId;
use App\Domain\NoSuchTrail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** The page of a trail; a trip is not taken. */
final readonly class ShowItAsTrail
{
    /** @return Pipeline<AdventureId, ShownTrail, NotAccepted|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureId::class, 'Show it as a trail')
            ->pipe(static fn (AdventureId $adventure): TrailQuery|NotAccepted => $adventure->isTrail
                ? new TrailQuery($adventure->asString())
                : new NotAccepted('a trip'))
            ->pipe(ShowTrail::class);
    }
}
