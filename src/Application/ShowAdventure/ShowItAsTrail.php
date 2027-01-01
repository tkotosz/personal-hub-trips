<?php

declare(strict_types=1);

namespace App\Application\ShowAdventure;

use App\Application\ShowAdventure\Data\AdventureQuery;
use App\Application\ShowTrail\Data\TrailQuery;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ShowTrail;
use App\Domain\AdventureKind;
use App\Domain\NoSuchTrail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\NotAccepted;
use Turnout\Pipeline\Pipeline;

/** The page of a trail; nothing else is taken. */
final readonly class ShowItAsTrail
{
    /** @return Pipeline<AdventureQuery, ShownTrail, NotAccepted|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureQuery::class, 'Show it as a trail')
            ->pipe(static fn (AdventureQuery $query): TrailQuery|NotAccepted
                => $query->adventure->kind === AdventureKind::Trail
                    ? new TrailQuery($query->adventure->asString(), $query->photosSeen)
                    : new NotAccepted('no trail'))
            ->pipe(ShowTrail::class);
    }
}
