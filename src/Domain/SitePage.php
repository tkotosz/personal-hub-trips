<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A trip, a trail or the page of a lake that is on the owner's site, and how it is shown there. */
final readonly class SitePage
{
    public function __construct(
        public AdventureId $adventure,
        public Slug $slug,
        /** With the text about it and the notes of its days or outings. Always true for a lake. */
        public bool $withNotes,
        public DateTimeImmutable $publishedAt,
        /** What the names of its pictures are made with (`SitePages::nextKey()`). */
        public string $key,
        /** Who made the trail: one is never on the site without. Null for a trip and a lake. */
        public ?TrailSource $source,
        /** Goes up with every change of the trip or the trail, and of what is shown. */
        public int $state = 0,
    ) {
    }

    /** What visitors know a photo by: the same as long as the page is on the site. It does not lead back to the hub. */
    public function pictureOf(HubId $photo): string
    {
        return substr(hash('sha256', "$this->key {$photo->asString()}"), 0, 32);
    }
}
