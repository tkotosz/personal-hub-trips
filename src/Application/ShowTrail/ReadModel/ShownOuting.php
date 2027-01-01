<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\ReadModel;

use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Passage;
use App\Domain\Uuid;
use App\Domain\Words;

/** An activity that is part of a trail, as the trail's page shows it. */
final readonly class ShownOuting
{
    /**
     * @param Day $day the one it started on
     * @param list<int> $stages the numbers of those it was on
     * @param list<TrailPhoto> $photos in the order they were taken
     * @param int $photoCount all that were taken on it
     * @param ?HubId $main the one the owner chose as the large one, also while it is not among the photos
     * @param ?Uuid $trip the planned one it was done on
     */
    public function __construct(
        public Activity $activity,
        public Day $day,
        public Passage $passage,
        public array $stages,
        public Words $note,
        public array $photos,
        public int $photoCount,
        public bool $arePhotosChosen,
        public ?HubId $main,
        public ?Uuid $trip = null,
    ) {
    }

    /** @param array<string, string> $thumbnails by the photo's id */
    public function withThumbnails(array $thumbnails): self
    {
        return clone($this, ['photos' => array_map(
            static fn (TrailPhoto $photo): TrailPhoto => $photo->withThumbnail($thumbnails),
            $this->photos,
        )]);
    }

    /** The large one, chosen by the owner. */
    public function mainPhoto(): ?TrailPhoto
    {
        return array_find(
            $this->photos,
            fn (TrailPhoto $photo): bool => $this->main?->equals($photo->photo->id) === true,
        );
    }
}
