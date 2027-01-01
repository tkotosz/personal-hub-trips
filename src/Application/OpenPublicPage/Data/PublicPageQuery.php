<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPage\Data;

use App\Domain\AdventureKind;

final readonly class PublicPageQuery
{
    /** @param AdventureKind $kind only one of this kind is looked for */
    public function __construct(public string $slug, public AdventureKind $kind)
    {
    }
}
