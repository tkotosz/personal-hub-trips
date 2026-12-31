<?php

declare(strict_types=1);

namespace App\Application\ShowAdventures\ReadModel;

final readonly class ListedAdventures
{
    /** @param list<ListedAdventure> $adventures the latest first */
    public function __construct(public array $adventures)
    {
    }
}
