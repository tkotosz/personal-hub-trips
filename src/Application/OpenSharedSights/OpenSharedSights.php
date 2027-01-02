<?php

declare(strict_types=1);

namespace App\Application\OpenSharedSights;

use App\Application\OpenSharedSights\Component\FindSights;
use App\Application\OpenSharedSights\Data\SharedSights;
use App\Application\OpenSharedSights\Data\SharedSightsQuery;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a guest sees the pictures of the sights in the plan of a shared trip. */
final readonly class OpenSharedSights
{
    /** @return Pipeline<SharedSightsQuery, SharedSights, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SharedSightsQuery::class, 'Open shared sights')
            ->pipe(FindSights::class);
    }
}
