<?php

declare(strict_types=1);

namespace App\Application\ShowTrips;

use App\Application\ShowTrips\Component\ListThem;
use App\Application\ShowTrips\Data\TripsQuery;
use App\Application\ShowTrips\ReadModel\ListedTrips;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: every trip with its cover. */
final readonly class ShowTrips
{
    /** @return Pipeline<TripsQuery, ListedTrips, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(TripsQuery::class, 'Show trips')
            ->pipe(ListThem::class);
    }
}
