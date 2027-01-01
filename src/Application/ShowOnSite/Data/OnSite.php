<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

use App\Domain\SitePage;

/** It is on the site, as the owner wants it there. */
final readonly class OnSite
{
    /**
     * @param bool $isPending the other services did not answer: visitors see what those said the last time, with what
     *     the owner decided now; the rest comes with the next copy (`RenewCopy`)
     */
    public function __construct(public SitePage $page, public bool $isPending)
    {
    }
}
