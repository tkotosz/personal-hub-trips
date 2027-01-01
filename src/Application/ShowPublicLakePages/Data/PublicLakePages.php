<?php

declare(strict_types=1);

namespace App\Application\ShowPublicLakePages\Data;

use App\Domain\PublicPage;

final readonly class PublicLakePages
{
    /** @param list<PublicPage> $pages the first one that was put on the site first */
    public function __construct(public array $pages)
    {
    }
}
