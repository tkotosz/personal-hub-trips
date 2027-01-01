<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

use App\Domain\Asked;
use App\Domain\Photo;
use App\Domain\Trail;

/** A trail, and what the other services say about its outings. */
final readonly class CountedTrail
{
    /**
     * @param list<OnTrail> $outings with the places they reached
     * @param Asked<array<string, Photo>> $photos those on its page, by id
     * @param array<string, int> $counts how many photos were taken, by the activity's id
     */
    public function __construct(
        public Trail $trail,
        public MeasuredTrail $measured,
        public array $outings,
        public Asked $photos,
        public array $counts,
    ) {
    }

    /**
     * The trail with other photos.
     *
     * @param Asked<array<string, Photo>> $photos
     */
    public function showing(Trail $trail, Asked $photos): self
    {
        return clone($this, ['trail' => $trail, 'photos' => $photos]);
    }
}
