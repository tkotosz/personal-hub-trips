<?php

declare(strict_types=1);

namespace App\Application\ShareTrip\Data;

final readonly class TripToShare
{
    public function __construct(public string $tripId, public bool $withPhotos, public bool $withNotes)
    {
    }
}
