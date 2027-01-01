<?php

declare(strict_types=1);

namespace App\Domain;

/** The owner's photos and videos, in the service photos. */
interface Photos
{
    /**
     * @return Asked<list<Photo>> those taken then, the first one first; whether they have pictures or clips is not said
     */
    public function in(Span $span): Asked;

    /**
     * @param list<Span> $spans
     * @return Asked<list<int>> how many were taken in each
     */
    public function count(array $spans): Asked;

    /**
     * @param list<HubId> $ids
     * @return Asked<array<string, Photo>> by id, in the same order, each without its thumbnail itself
     *     (`thumbnails()`); one that no longer exists is left out
     */
    public function of(array $ids): Asked;

    /**
     * The thumbnails themselves, for the copies others see. They are large: many of them take seconds.
     *
     * @param list<HubId> $ids
     * @return array<string, string> WebP in Base64, by the photo's id; without those that have none
     * @throws SourceUnavailable
     */
    public function thumbnails(array $ids): array;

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
