<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Plan\PlannedTrip;
use App\Domain\Trails;
use Psr\Clock\ClockInterface;

/** Trips as a year shows them: with how far each is, and what the trail it is an outing on is called. */
final readonly class YearTrips
{
    public function __construct(private Trails $trails, private ClockInterface $clock)
    {
    }

    /**
     * @param list<PlannedTrip> $trips
     * @return list<YearTrip>
     */
    public function of(array $trips): array
    {
        $now = $this->clock->now();
        $names = [];
        if (array_any($trips, static fn (PlannedTrip $trip): bool => $trip->trailId() !== null)) {
            foreach ($this->trails->all() as $trail) {
                $names[$trail->id->asString()] = $trail->name;
            }
        }

        return array_map(static fn (PlannedTrip $trip): YearTrip => new YearTrip(
            $trip,
            $trip->period->stateAt($now, $trip->zone),
            $names[$trip->trailId() ?? ''] ?? null,
        ), $trips);
    }
}
