<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

use App\Domain\SitePage;
use App\Domain\Trail;
use App\Domain\TrailLine;

final readonly class FoundTrail
{
    /** @param ?SitePage $site null when it is not on the owner's site */
    public function __construct(public Trail $trail, public TrailLine $line, public ?SitePage $site)
    {
    }
}
