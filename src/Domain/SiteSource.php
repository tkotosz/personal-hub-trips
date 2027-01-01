<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * What the services said about the activities and the photos of a trip or a trail when a copy for the owner's site was
 * made. It is not public: `PublicCopy` says what is.
 */
final readonly class SiteSource
{
    /**
     * @param list<Activity> $activities the first one first
     * @param array<string, list<int>> $heights along the way of each, by its id
     * @param array<string, Photo> $photos by id, each with where it belongs on a map as its position
     * @param array<string, HubId> $placedBy the activity whose recording says where, by the photo's id; none for one
     *     that says so itself
     * @param array<string, OnWay> $onWay where along the way it was taken, by the photo's id; on a trip of one day
     */
    public function __construct(
        public array $activities,
        public array $heights,
        public array $photos,
        public array $placedBy = [],
        public array $onWay = [],
    ) {
    }

    /**
     * Where a photo belongs on a map.
     *
     * @param list<Activity> $activities those visitors see: the way of another one must not show through its photos
     */
    public function placeOf(Photo $photo, array $activities): ?Position
    {
        $by = $this->placedBy[$photo->id->asString()] ?? null;

        return $by === null || array_any($activities, static fn (Activity $seen): bool => $seen->id->equals($by))
            ? $photo->position
            : null;
    }

    /** @param list<Activity> $activities the first one first */
    public function withActivities(array $activities): self
    {
        return new self($activities, $this->heights, $this->photos, $this->placedBy, $this->onWay);
    }

    /** @param array<string, Photo> $photos */
    public function with(array $photos): self
    {
        return new self($this->activities, $this->heights, $photos, $this->placedBy, $this->onWay);
    }
}
