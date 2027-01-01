<?php

declare(strict_types=1);

namespace App\Application\OpenPublicClip;

use App\Application\OpenPublicClip\Component\OpenIt;
use App\Application\OpenPublicClip\Data\PublicClipQuery;
use App\Domain\ClipPart;
use App\Domain\NoSuchPage;
use App\Domain\PastItsEnd;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor plays a video of the owner's site. Only those on its pages can be had. */
final readonly class OpenPublicClip
{
    /** @return Pipeline<PublicClipQuery, ClipPart, NoSuchPage|PastItsEnd|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicClipQuery::class, 'Open public clip')
            ->pipe(OpenIt::class);
    }
}
