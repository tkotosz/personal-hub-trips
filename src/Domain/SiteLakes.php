<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * The list of the lakes on the owner's site, with the copy visitors get. Whoever writes it waits for the one before.
 * Services are asked before that; `$make` is called only then, and reads the lakes itself: what the owner took away in
 * the meantime is not in the copy.
 */
interface SiteLakes
{
    public function settings(): SiteLakeList;

    /**
     * Another title or text, or another answer to whether it is on the site. Its copy is made anew from what the
     * services said the last time, and again soon; one that is off has none.
     *
     * @param callable(SiteSource): ?array<string, mixed> $make null when there is nothing to show
     */
    public function save(SiteLakeList $list, callable $make): void;

    /**
     * Makes the copy anew from what the services said the last time, for a change of the owner's, within that change.
     * Nothing happens while it is off the site, or has no copy yet.
     *
     * @param callable(SiteSource): ?array<string, mixed> $make
     */
    public function rebuild(callable $make): void;

    /**
     * Makes the copy anew from what the services just said. Nothing happens while it is off the site.
     *
     * @param callable(SiteSource): ?array<string, mixed> $make
     */
    public function publish(SiteSource $source, callable $make, DateTimeImmutable $now): void;

    /** Whether it is on the site, and its copy was made before that time or the owner changed something since. */
    public function isDue(DateTimeImmutable $before): bool;
}
