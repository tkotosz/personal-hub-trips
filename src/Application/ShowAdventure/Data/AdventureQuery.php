<?php

declare(strict_types=1);

namespace App\Application\ShowAdventure\Data;

use App\Domain\AdventureId;

final readonly class AdventureQuery
{
    /** @param list<string> $photosSeen those its page shows the owner: a suggestion with one of them stays as it is */
    public function __construct(public AdventureId $adventure, public array $photosSeen = [])
    {
    }
}
