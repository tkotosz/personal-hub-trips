<?php

declare(strict_types=1);

namespace App\Application\StopSharing\Data;

final readonly class TripToHide
{
    public function __construct(public string $tripId)
    {
    }
}
