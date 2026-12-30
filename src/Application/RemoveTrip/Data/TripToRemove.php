<?php

declare(strict_types=1);

namespace App\Application\RemoveTrip\Data;

final readonly class TripToRemove
{
    public function __construct(public string $id)
    {
    }
}
