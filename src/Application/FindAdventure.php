<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\AdventureId;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\NoSuchAdventure;
use App\Domain\NoSuchTrip;
use App\Domain\Trail;
use App\Domain\Trip;
use App\Domain\Uuid;

/** The trip, the trail or the lake an id is of. */
final readonly class FindAdventure
{
    public function __construct(private FindTrip $trips, private FindTrail $trails, private Lakes $lakes)
    {
    }

    public function by(string $id): Trip|Trail|Lake|NoSuchAdventure
    {
        $trip = $this->trips->by($id);
        $found = $trip instanceof NoSuchTrip ? $this->trails->by($id) : $trip;

        return $found instanceof Trip || $found instanceof Trail ? $found : $this->lake($id) ?? new NoSuchAdventure();
    }

    public function idOf(string $id): AdventureId|NoSuchAdventure
    {
        $found = $this->by($id);

        return $found instanceof NoSuchAdventure ? $found : AdventureId::of($found);
    }

    private function lake(string $id): ?Lake
    {
        $id = Uuid::from($id);

        return $id instanceof Uuid ? $this->lakes->of($id) : null;
    }
}
