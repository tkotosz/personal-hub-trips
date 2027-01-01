<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\Photo;
use App\Domain\Share;
use App\Domain\SitePage;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\Trip;

/** A trip, as its page shows it. */
final readonly class ShownTrip
{
    /**
     * @param list<ShownDay> $days
     * @param ?Share $share as it was before the trip was read; null when only the owner sees it
     * @param ?SitePage $site as it was before the trip was read; null when it is not on the owner's site
     */
    public function __construct(
        public Trip $trip,
        public array $days,
        public ?ShownPhoto $cover,
        public ?Share $share = null,
        public ?SitePage $site = null,
    ) {
    }

    /** @return list<Photo> those of its days, and the cover once more */
    public function photos(): array
    {
        $photos = $this->cover === null ? [] : [$this->cover->photo];
        foreach ($this->days as $day) {
            foreach ($day->photos as $shown) {
                $photos[] = $shown->photo;
            }
        }

        return $photos;
    }

    /** @param array<string, string> $thumbnails by the photo's id */
    public function withThumbnails(array $thumbnails): self
    {
        return clone($this, [
            'days' => array_map(static fn (ShownDay $day): ShownDay => $day->withThumbnails($thumbnails), $this->days),
            'cover' => $this->cover?->withThumbnail($thumbnails),
        ]);
    }

    public function distanceMeters(): float
    {
        return array_sum(array_map(static fn (ShownDay $day): float => $day->distanceMeters(), $this->days));
    }

    public function durationSeconds(): int
    {
        return array_sum(array_map(static fn (ShownDay $day): int => $day->durationSeconds(), $this->days));
    }

    public function elevationGainMeters(): float
    {
        return array_sum(array_map(static fn (ShownDay $day): float => $day->elevationGainMeters(), $this->days));
    }

    public function elevationLossMeters(): ?float
    {
        return ShownActivity::lossOf(
            array_merge(...array_map(static fn (ShownDay $day): array => $day->activities, $this->days)),
        );
    }

    /** Those the owner was never in before the trip. */
    public function newTowns(): int
    {
        return array_sum(array_map(static fn (ShownDay $day): int => count(array_filter(
            $day->towns(),
            static fn (TownReached $town): bool => $town->isFirst,
        )), $this->days));
    }

    /** Those the owner had not reached before the trip. */
    public function newSummits(): int
    {
        return array_sum(array_map(static fn (ShownDay $day): int => count(array_filter(
            $day->summits(),
            static fn (SummitReached $summit): bool => $summit->isFirst,
        )), $this->days));
    }
}
