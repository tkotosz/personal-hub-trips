<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\AdventureId;
use App\Domain\Lake;
use App\Domain\NoSuchAdventure;
use App\Domain\Trail;
use App\Domain\Trip;

/** The trip, the trail or the lake an id is of. */
final readonly class FindAdventure
{
    public function __construct(private FindTrip $trips, private FindTrail $trails, private FindLake $lakes)
    {
    }

    public function by(string $id): Trip|Trail|Lake|NoSuchAdventure
    {
        $trip = $this->trips->by($id);
        if ($trip instanceof Trip) {
            return $trip;
        }
        $trail = $this->trails->by($id);
        if ($trail instanceof Trail) {
            return $trail;
        }
        $lake = $this->lakes->by($id);

        return $lake instanceof Lake ? $lake : new NoSuchAdventure();
    }

    public function idOf(string $id): AdventureId|NoSuchAdventure
    {
        $found = $this->by($id);

        return $found instanceof NoSuchAdventure ? $found : AdventureId::of($found);
    }
}
