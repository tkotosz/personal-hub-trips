<?php

declare(strict_types=1);

namespace App\Application\ShowPublicLakes\Component;

use App\Application\ShowPublicLakes\Data\PublicLakesQuery;
use App\Domain\NoSuchPage;
use App\Domain\PublicLakeList;
use App\Domain\PublicPages;

final readonly class ReadList
{
    public function __construct(private PublicPages $pages)
    {
    }

    public function __invoke(PublicLakesQuery $query): PublicLakeList|NoSuchPage
    {
        return $this->pages->lakes() ?? new NoSuchPage();
    }
}
