<?php

declare(strict_types=1);

namespace App\Application\ShowAdventures;

use App\Application\ShowAdventures\Component\ListThem;
use App\Application\ShowAdventures\Data\AdventuresQuery;
use App\Application\ShowAdventures\ReadModel\ListedAdventures;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: every trip and every trail in one list. */
final readonly class ShowAdventures
{
    /** @return Pipeline<AdventuresQuery, ListedAdventures, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AdventuresQuery::class, 'Show adventures')
            ->pipe(ListThem::class);
    }
}
