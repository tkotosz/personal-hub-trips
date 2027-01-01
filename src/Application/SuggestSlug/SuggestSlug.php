<?php

declare(strict_types=1);

namespace App\Application\SuggestSlug;

use App\Application\SuggestSlug\Component\Suggest;
use App\Application\SuggestSlug\Data\SlugQuery;
use App\Domain\Slug;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: what the address of a trip, a trail or a lake on the owner's site would be called. */
final readonly class SuggestSlug
{
    /** @return Pipeline<SlugQuery, Slug, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SlugQuery::class, 'Suggest slug')
            ->pipe(Suggest::class);
    }
}
