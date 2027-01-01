<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

use App\Domain\SitePage;
use App\Domain\Trail;
use App\Domain\TrailLine;
use App\Domain\TrailSource;

final readonly class FoundTrail
{
    /**
     * @param ?SitePage $site null when it is not on the owner's site
     * @param ?TrailSource $siteSource who made it, as last named for the site; null when never named
     * @param list<string> $photosSeen those its page shows the owner now
     */
    public function __construct(
        public Trail $trail,
        public TrailLine $line,
        public ?SitePage $site,
        public ?TrailSource $siteSource,
        public array $photosSeen,
    ) {
    }
}
