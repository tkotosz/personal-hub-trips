<?php

declare(strict_types=1);

namespace App\Application\MakePreview;

use App\Application\MakePreview\Component\FindNext;
use App\Application\MakePreview\Component\MakeIt;
use App\Application\MakePreview\Data\NextPreview;
use App\Application\MakePreview\Data\PreviewMade;
use App\Application\MakePreview\Error\NoPreviewOfIt;
use App\Application\MakePreview\Error\NothingToMake;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/**
 * The use case: the cover of a page on the owner's site gets its picture for links to the page. After the copy, which
 * never waits for it: until then the page has none.
 */
final readonly class MakePreview
{
    /** @return Pipeline<NextPreview, PreviewMade, NothingToMake|NoPreviewOfIt|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(NextPreview::class, 'Make preview')
            ->pipe(FindNext::class)
            ->pipe(MakeIt::class);
    }
}
