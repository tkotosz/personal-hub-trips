<?php

declare(strict_types=1);

namespace App\Application\ShowPublicAdventures;

use App\Application\ShowPublicAdventures\Component\ReadCards;
use App\Application\ShowPublicAdventures\Data\PublicAdventuresQuery;
use App\Application\ShowPublicAdventures\Data\PublicCards;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor sees what the owner put on their site. */
final readonly class ShowPublicAdventures
{
    /** @return Pipeline<PublicAdventuresQuery, PublicCards, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicAdventuresQuery::class, 'Show public adventures')
            ->pipe(ReadCards::class);
    }
}
