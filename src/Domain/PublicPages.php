<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Plan\PublicPlan;
use DateTimeImmutable;

/** What visitors of the owner's site read: the copies made for them, and nothing they were made of. */
interface PublicPages
{
    /** @return list<PublicPage> the card of each: those under way first, then the latest first */
    public function cards(): array;

    /** @return list<PublicPlan> trips that are still to come, the next one first */
    public function plans(DateTimeImmutable $now): array;

    /**
     * The card of the page a slug leads to, one it had before too. A lake has none: its content stands in for it.
     */
    public function cardAt(Slug $slug): ?PublicPage;

    /** The content of the page a slug leads to, if it is one of this kind. */
    public function contentAt(Slug $slug, AdventureKind $kind): ?PublicPage;

    /** The list of the lakes. Null while it is off the site, or was not copied yet. */
    public function lakes(): ?PublicLakeList;

    /** @return list<PublicPage> the content of each page of a lake, the first one that was put on first */
    public function lakePages(): array;

    public function picture(string $name): ?PublicPicture;

    /** @return ?string the bytes of the JPEG; null unless it is the cover of a page, and made */
    public function preview(string $name): ?string;
}
