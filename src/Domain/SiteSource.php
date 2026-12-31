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
     */
    public function __construct(public array $activities, public array $heights, public array $photos)
    {
    }

    /** @param array<string, Photo> $photos */
    public function with(array $photos): self
    {
        return new self($this->activities, $this->heights, $photos);
    }
}
