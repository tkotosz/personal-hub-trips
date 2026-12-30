<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Data;

final readonly class TripQuery
{
    public function __construct(public string $id)
    {
    }
}
