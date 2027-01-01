<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The copies others get, of shared trips and of what is on the owner's site: which one is made anew next. */
interface Renewals
{
    /**
     * The one that waits longest of those whose copy is not as it is now, or was made before a time. It is the last
     * one to be given again, so one that can't be renewed holds up no other.
     *
     * @param DateTimeImmutable $unfinishedBefore the same for a page of the site where a photo has no large picture yet
     */
    public function next(
        DateTimeImmutable $before,
        DateTimeImmutable $unfinishedBefore,
        DateTimeImmutable $now,
    ): ?AdventureId;
}
