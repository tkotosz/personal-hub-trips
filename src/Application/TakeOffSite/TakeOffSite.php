<?php

declare(strict_types=1);

namespace App\Application\TakeOffSite;

use App\Application\TakeOffSite\Component\TakeOff;
use App\Application\TakeOffSite\Data\AdventureToHide;
use App\Domain\AdventureId;
use App\Domain\NoSuchAdventure;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a trip, a trail or the page of a lake is gone from the owner's site, with its pictures. Its address stays kept for it. */
final readonly class TakeOffSite
{
    /** @return Pipeline<AdventureToHide, AdventureId, NoSuchAdventure|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventureToHide::class, 'Take off site')
            ->pipe(TakeOff::class);
    }
}
