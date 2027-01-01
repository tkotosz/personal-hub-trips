<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's photos and videos, in the service photos. */
interface Photos
{
    /**
     * @return list<Photo> those taken then, the first one first, without their pictures
     * @throws SourceUnavailable
     */
    public function in(Span $span): array;

    /**
     * @param list<Span> $spans
     * @return list<int> how many were taken in each
     * @throws SourceUnavailable
     */
    public function count(array $spans): array;

    /**
     * @param list<HubId> $ids
     * @return array<string, Photo> by id, with their pictures; one that no longer exists is left out
     * @throws SourceUnavailable
     */
    public function of(array $ids): array;

    /**
     * Has the large pictures of some photos made, and the clips of the videos among them, for when they are looked
     * at.
     *
     * @param list<HubId> $ids all of photos that exist
     * @throws SourceUnavailable
     */
    public function wantLarge(array $ids): void;

    /**
     * Has the clips of some videos made.
     *
     * @param list<HubId> $ids all of videos that exist
     * @throws SourceUnavailable
     */
    public function wantClips(array $ids): void;
}
