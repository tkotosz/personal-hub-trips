<?php

declare(strict_types=1);

namespace App\Domain;

/** Something visitors of the owner's site read: a card or the content of a page. */
final readonly class PublicPage
{
    /** @param string $json as `PublicCopy` has it */
    public function __construct(public Slug $slug, public string $json)
    {
    }
}
