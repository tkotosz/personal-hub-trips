<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Data;

use App\Domain\Activity;
use App\Domain\Asked;
use App\Domain\Day;
use App\Domain\Photo;
use App\Domain\Share;
use App\Domain\SitePage;
use App\Domain\Trip;

/** A trip, and what the other services say about it. */
final readonly class AskedTrip
{
    /**
     * @param list<Activity> $activities all of its days
     * @param Asked<array<string, Photo>> $photos those on its page, by id
     * @param array<string, int> $counts how many photos were taken, by day
     * @param list<string> $photosSeen those its page shows the owner now
     */
    public function __construct(
        public Trip $trip,
        public array $activities,
        public Asked $photos,
        public array $counts,
        public ?Share $share,
        public ?SitePage $site,
        public array $photosSeen,
    ) {
    }

    /**
     * The trip with other photos.
     *
     * @param Asked<array<string, Photo>> $photos
     */
    public function showing(Trip $trip, Asked $photos): self
    {
        return clone($this, ['trip' => $trip, 'photos' => $photos]);
    }

    public function photosOn(Day $day): int
    {
        return $this->counts[$day->asString()] ?? 0;
    }
}
