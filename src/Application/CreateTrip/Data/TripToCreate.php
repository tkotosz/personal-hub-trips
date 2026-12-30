<?php

declare(strict_types=1);

namespace App\Application\CreateTrip\Data;

final readonly class TripToCreate
{
    public function __construct(
        public string $name,
        public string $from,
        public string $to,
        public string $timeZone,
    ) {
    }
}
