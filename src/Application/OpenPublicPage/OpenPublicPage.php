<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPage;

use App\Application\OpenPublicPage\Component\ReadPage;
use App\Application\OpenPublicPage\Data\PublicPageQuery;
use App\Domain\NoSuchPage;
use App\Domain\PublicPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor opens the page of a trip, a trail or a lake, by the address it has or one it had. */
final readonly class OpenPublicPage
{
    /** @return Pipeline<PublicPageQuery, PublicPage, NoSuchPage|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicPageQuery::class, 'Open public page')
            ->pipe(ReadPage::class);
    }
}
