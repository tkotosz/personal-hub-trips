<?php

declare(strict_types=1);

namespace App\Application\ShowTrips\ReadModel;

use App\Domain\Photo;
use App\Domain\Trip;

final readonly class ListedTrip
{
    public function __construct(public Trip $trip, public ?Photo $cover, public bool $isShared)
    {
    }
}
