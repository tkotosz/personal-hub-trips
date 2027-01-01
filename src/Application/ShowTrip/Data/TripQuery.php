<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Data;

final readonly class TripQuery
{
    /** @param list<string> $photosSeen those its page shows the owner: a suggestion with one of them stays as it is */
    public function __construct(public string $id, public array $photosSeen = [])
    {
    }
}
