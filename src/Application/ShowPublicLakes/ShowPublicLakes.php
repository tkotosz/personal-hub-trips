<?php

declare(strict_types=1);

namespace App\Application\ShowPublicLakes;

use App\Application\ShowPublicLakes\Component\ReadList;
use App\Application\ShowPublicLakes\Data\PublicLakesQuery;
use App\Domain\NoSuchPage;
use App\Domain\PublicLakeList;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor of the owner's site sees which lakes they rode around, and which are still to come. */
final readonly class ShowPublicLakes
{
    /** @return Pipeline<PublicLakesQuery, PublicLakeList, NoSuchPage|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicLakesQuery::class, 'Show public lakes')
            ->pipe(ReadList::class);
    }
}
