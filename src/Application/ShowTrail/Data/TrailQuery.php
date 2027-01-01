<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

final readonly class TrailQuery
{
    /** @param list<string> $photosSeen those its page shows the owner: a suggestion with one of them stays as it is */
    public function __construct(public string $id, public array $photosSeen = [])
    {
    }
}
