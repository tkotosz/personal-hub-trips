<?php

declare(strict_types=1);

namespace App\Application\ShowTrips\Component;

use App\Application\ShowTrips\Data\TripsQuery;
use App\Application\ShowTrips\ReadModel\ListedTrip;
use App\Application\ShowTrips\ReadModel\ListedTrips;
use App\Domain\Photos;
use App\Domain\Shares;
use App\Domain\Trip;
use App\Domain\Trips;

final readonly class ListThem
{
    public function __construct(private Trips $trips, private Photos $photos, private Shares $shares)
    {
    }

    public function __invoke(TripsQuery $query): ListedTrips
    {
        $trips = $this->trips->all();
        $covers = $this->photos->of(array_values(array_filter(array_map(
            static fn (Trip $trip) => $trip->coverPhoto(),
            $trips,
        ))))->answer();

        $shares = $this->shares->all();

        return new ListedTrips(array_map(static fn (Trip $trip): ListedTrip => new ListedTrip(
            $trip,
            $covers[$trip->coverPhoto()?->asString() ?? ''] ?? null,
            isset($shares[$trip->id->asString()]),
        ), $trips));
    }
}
