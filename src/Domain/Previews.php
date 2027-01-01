<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * The previews of the pages on the owner's site: a picture of the cover, which stands beside a link to the page
 * elsewhere. Which ones there have to be follows from the copies (`SitePages`); they are made after them.
 */
interface Previews
{
    /**
     * A cover without its preview, one never tried first. It is not given again until it was tried before a time that
     * has come, so one that can't be made holds up no other.
     */
    public function next(DateTimeImmutable $before, DateTimeImmutable $now): ?Cover;

    /** Keeps the preview, unless that is no longer the cover, or no longer on the site. */
    public function put(Cover $cover, string $jpeg): void;
}
