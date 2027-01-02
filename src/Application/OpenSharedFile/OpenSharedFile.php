<?php

declare(strict_types=1);

namespace App\Application\OpenSharedFile;

use App\Application\OpenSharedFile\Component\ReadFile;
use App\Application\OpenSharedFile\Data\SharedFile;
use App\Application\OpenSharedFile\Data\SharedFileQuery;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a guest takes a GPX file of the plan of a shared trip. Only those in the plan can be had. */
final readonly class OpenSharedFile
{
    /** @return Pipeline<SharedFileQuery, SharedFile, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SharedFileQuery::class, 'Open shared file')
            ->pipe(ReadFile::class);
    }
}
