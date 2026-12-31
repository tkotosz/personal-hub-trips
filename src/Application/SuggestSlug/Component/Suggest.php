<?php

declare(strict_types=1);

namespace App\Application\SuggestSlug\Component;

use App\Application\SlugFor;
use App\Application\SuggestSlug\Data\SlugQuery;
use App\Domain\Slug;

final readonly class Suggest
{
    public function __construct(private SlugFor $slug)
    {
    }

    public function __invoke(SlugQuery $query): Slug
    {
        return $this->slug->of($query->shown);
    }
}
