<?php

declare(strict_types=1);

namespace App\Application\ShowPublicLakePages\Component;

use App\Application\ShowPublicLakePages\Data\PublicLakePages;
use App\Application\ShowPublicLakePages\Data\PublicLakePagesQuery;
use App\Domain\PublicPages;

final readonly class ReadPages
{
    public function __construct(private PublicPages $pages)
    {
    }

    public function __invoke(PublicLakePagesQuery $query): PublicLakePages
    {
        return new PublicLakePages($this->pages->lakePages());
    }
}
