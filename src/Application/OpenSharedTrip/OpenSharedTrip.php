<?php

declare(strict_types=1);

namespace App\Application\OpenSharedTrip;

use App\Application\OpenSharedTrip\Component\FindContent;
use App\Application\OpenSharedTrip\Data\SharedContent;
use App\Application\OpenSharedTrip\Data\SharedTripQuery;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a guest opens a shared trip. An address that was never one and one no longer shared look the same. */
final readonly class OpenSharedTrip
{
    /** @return Pipeline<SharedTripQuery, SharedContent, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SharedTripQuery::class, 'Open shared trip')
            ->pipe(FindContent::class);
    }
}
