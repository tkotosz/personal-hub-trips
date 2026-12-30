<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowTrips\Data\TripsQuery;
use App\Application\ShowTrips\ReadModel\ListedTrip;
use App\Application\ShowTrips\ReadModel\ListedTrips;
use App\Application\ShowTrips\ShowTrips;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowTrips use case (features/show_trips.feature). */
final class ShowTripsContext implements Context
{
    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    #[When('the owner opens the list of trips')]
    public function theOwnerOpensTheList(): void
    {
        $this->last->value = $this->pipelines->run(ShowTrips::class, new TripsQuery());
    }

    #[Then('the trips are :names')]
    public function theTripsAre(string $names): void
    {
        Assert::same(implode(', ', array_map(
            static fn (ListedTrip $trip): string => $trip->trip->name->asString(),
            $this->listed()->trips,
        )), $names);
    }

    #[Then('there are no trips')]
    public function thereAreNone(): void
    {
        Assert::same($this->listed()->trips, []);
    }

    #[Then(':name has a cover')]
    public function itHasACover(string $name): void
    {
        Assert::notNull($this->trip($name)->cover);
    }

    #[Then(':name has no cover')]
    public function itHasNoCover(string $name): void
    {
        Assert::null($this->trip($name)->cover);
    }

    private function trip(string $name): ListedTrip
    {
        $trip = array_find(
            $this->listed()->trips,
            static fn (ListedTrip $trip): bool => $trip->trip->name->asString() === $name,
        );
        Assert::notNull($trip);

        return $trip;
    }

    private function listed(): ListedTrips
    {
        Assert::isInstanceOf($this->last->value, ListedTrips::class);

        return $this->last->value;
    }
}
