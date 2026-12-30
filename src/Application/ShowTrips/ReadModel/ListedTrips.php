<?php

declare(strict_types=1);

namespace App\Application\ShowTrips\ReadModel;

final readonly class ListedTrips
{
    /** @param list<ListedTrip> $trips the one that began last first */
    public function __construct(public array $trips)
    {
    }
}
