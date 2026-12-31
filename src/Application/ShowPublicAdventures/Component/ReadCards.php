<?php

declare(strict_types=1);

namespace App\Application\ShowPublicAdventures\Component;

use App\Application\ShowPublicAdventures\Data\PublicAdventuresQuery;
use App\Application\ShowPublicAdventures\Data\PublicCards;
use App\Domain\PublicPages;

final readonly class ReadCards
{
    public function __construct(private PublicPages $pages)
    {
    }

    public function __invoke(PublicAdventuresQuery $query): PublicCards
    {
        return new PublicCards($this->pages->cards());
    }
}
