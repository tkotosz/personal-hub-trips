<?php

declare(strict_types=1);

namespace App\Application\ShowTrip;

use App\Application\ShowTrip\Component\CountPhotos;
use App\Application\ShowTrip\Component\FindIt;
use App\Application\ShowTrip\Component\PutTogether;
use App\Application\ShowTrip\Component\SuggestPhotos;
use App\Application\ShowTrip\Data\TripQuery;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: everything on a trip's page, from what the owner decided and what the activities and the photos of
 * its days say.
 */
final readonly class ShowTrip
{
    /** @return Pipeline<TripQuery, ShownTrip, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TripQuery::class, 'Show trip')
            ->pipe(FindIt::class)
            ->pipe(CountPhotos::class)
            ->pipe(SuggestPhotos::class)
            ->pipe(PutTogether::class);
    }
}
