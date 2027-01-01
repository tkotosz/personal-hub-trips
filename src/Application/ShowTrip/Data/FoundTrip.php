<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Data;

use App\Domain\Share;
use App\Domain\SitePage;
use App\Domain\Trip;

final readonly class FoundTrip
{
    /**
     * @param ?Share $share null when only the owner sees it
     * @param ?SitePage $site null when it is not on the owner's site
     * @param list<string> $photosSeen those its page shows the owner now
     */
    public function __construct(
        public Trip $trip,
        public ?Share $share,
        public ?SitePage $site,
        public array $photosSeen,
    ) {
    }
}
