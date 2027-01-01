<?php

declare(strict_types=1);

namespace App\Application\OpenSharedClip;

use App\Application\OpenSharedClip\Component\OpenIt;
use App\Application\OpenSharedClip\Data\SharedClipQuery;
use App\Domain\ClipPart;
use App\Domain\NoSuchTrip;
use App\Domain\PastItsEnd;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a guest plays a video of a shared trip. Only those on its page can be had. */
final readonly class OpenSharedClip
{
    /** @return Pipeline<SharedClipQuery, ClipPart, NoSuchTrip|PastItsEnd|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SharedClipQuery::class, 'Open shared clip')
            ->pipe(OpenIt::class);
    }
}
