<?php

declare(strict_types=1);

namespace App\Application\ShowPublicLakePages;

use App\Application\ShowPublicLakePages\Component\ReadPages;
use App\Application\ShowPublicLakePages\Data\PublicLakePages;
use App\Application\ShowPublicLakePages\Data\PublicLakePagesQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor of the owner's site sees the lakes that have a page there. */
final readonly class ShowPublicLakePages
{
    /** @return Pipeline<PublicLakePagesQuery, PublicLakePages, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicLakePagesQuery::class, 'Show public lake pages')
            ->pipe(ReadPages::class);
    }
}
