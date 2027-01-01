<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

use App\Domain\Activity;
use App\Domain\Asked;
use App\Domain\Photo;
use App\Domain\Plan\PlannedTrip;
use App\Domain\SitePage;
use App\Domain\Trail;
use App\Domain\TrailLine;
use App\Domain\TrailSource;

/** A trail, and what the owner's activities have to do with it. */
final readonly class MeasuredTrail
{
    /**
     * @param list<OnTrail> $outings those that are part of it, the first one first
     * @param list<OnTrail> $asked those the owner has not answered yet, the likely ones first, then the latest
     * @param list<Activity> $declined those the owner said no to
     * @param list<PlannedTrip> $planned the outings that are planned on it, those that are over too
     * @param Asked<array<string, Photo>> $photos those on its page, by id
     * @param ?SitePage $site null when it is not on the owner's site
     * @param ?TrailSource $siteSource who made it, as last named for the site; null when never named
     * @param list<string> $photosSeen those its page shows the owner now
     */
    public function __construct(
        public Trail $trail,
        public TrailLine $line,
        public array $outings,
        public array $asked,
        public array $declined,
        public array $planned,
        public Asked $photos,
        public ?SitePage $site,
        public ?TrailSource $siteSource,
        public array $photosSeen,
    ) {
    }
}
