<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The trips, trails and pages of lakes on the owner's site, each with the copy visitors get. What visitors read is `PublicPages`. */
interface SitePages
{
    /** One nobody can guess, for the pictures of a page that is put on now. */
    public function nextKey(): string;

    /** @return array<string, SitePage> those on the site, by the id of the trip or the trail */
    public function all(): array;

    /** Null when it is not on the site. */
    public function of(AdventureId $adventure): ?SitePage;

    /** The slug it has, or had when it was taken off. */
    public function slugOf(AdventureId $adventure): ?Slug;

    /** Who made the trail, as last named for the site, also when it was taken off. Null when never named. */
    public function sourceOf(AdventureId $adventure): ?TrailSource;

    /** Whether it may have this slug: no other one ever had it. */
    public function isFree(Slug $slug, AdventureId $for): bool;

    /**
     * Puts it on the site, or changes how it is shown. One that was not on it is seen once its copy is published; the
     * copy of one that was is made anew with the change, as `rebuild()` does.
     *
     * @param callable(SitePage, SiteSource): ?PublicCopy $make reads the trip or the trail itself, when it is called:
     *     no change of it can come in between then
     * @return bool false when the slug is another's: nothing changed
     */
    public function keep(SitePage $page, callable $make): bool;

    /** Its copy and its pictures are gone for good; its slug stays kept for it. */
    public function takeOff(AdventureId $adventure): void;

    /**
     * Puts a copy in place, unless the trip or the trail or how it is shown changed since the page was read: that copy
     * could hold what the owner has just taken away.
     *
     * @param ?int $askedIn the state the page was in when the services were asked. When it is another one by now the
     *     copy lacks what came since, and is made anew soon; null: always
     * @param ?PublicCopy $copy null when there is nothing to show
     */
    public function publish(
        SitePage $page,
        ?int $askedIn,
        SiteSource $source,
        ?PublicCopy $copy,
        DateTimeImmutable $now,
    ): void;

    /**
     * Makes the copy anew from what the services said the last time, for a change of the owner's: called within that
     * change (`Trips::change()`), so both happen or none. A page without a copy stays without one.
     *
     * @param callable(SitePage, SiteSource): ?PublicCopy $make
     */
    public function rebuild(AdventureId $adventure, callable $make): void;

    /**
     * The same with what was just said about the activities, while nobody says anything about the photos. The page
     * waits for a whole copy as it did before.
     *
     * @param list<Activity> $activities the first one first
     * @param callable(SitePage, SiteSource): ?PublicCopy $make
     */
    public function rebuildWith(AdventureId $adventure, array $activities, callable $make): void;
}
