<?php

declare(strict_types=1);

namespace App\Application\ShowPublicAdventures\Data;

use App\Domain\PublicPage;

final readonly class PublicCards
{
    /** @param list<PublicPage> $cards */
    public function __construct(public array $cards)
    {
    }
}
