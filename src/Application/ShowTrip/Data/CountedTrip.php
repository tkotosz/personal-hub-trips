<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Data;

use App\Domain\Day;
use App\Domain\Share;
use App\Domain\SitePage;
use App\Domain\Trip;

/** A trip, and how many photos each of its days has. */
final readonly class CountedTrip
{
    /**
     * @param array<string, int> $photos by day
     * @param list<string> $photosSeen those its page shows the owner now
     */
    public function __construct(
        public Trip $trip,
        public array $photos,
        public ?Share $share = null,
        public ?SitePage $site = null,
        public array $photosSeen = [],
    ) {
    }

    public function photosOn(Day $day): int
    {
        return $this->photos[$day->asString()] ?? 0;
    }
}
