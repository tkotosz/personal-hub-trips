<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\AdventureId;
use App\Domain\NoSuchAdventure;
use App\Domain\NoSuchTrip;
use App\Domain\Trail;
use App\Domain\Trip;

/** The trip or the trail an id is of. */
final readonly class FindAdventure
{
    public function __construct(private FindTrip $trips, private FindTrail $trails)
    {
    }

    public function by(string $id): Trip|Trail|NoSuchAdventure
    {
        $trip = $this->trips->by($id);
        $found = $trip instanceof NoSuchTrip ? $this->trails->by($id) : $trip;

        return $found instanceof Trip || $found instanceof Trail ? $found : new NoSuchAdventure();
    }

    public function idOf(string $id): AdventureId|NoSuchAdventure
    {
        $found = $this->by($id);

        return $found instanceof NoSuchAdventure ? $found : AdventureId::of($found);
    }
}
