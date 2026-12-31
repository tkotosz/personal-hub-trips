<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPage\Data;

final readonly class PublicPageQuery
{
    /** @param bool $isTrail only a trail is looked for, else only a trip */
    public function __construct(public string $slug, public bool $isTrail)
    {
    }
}
