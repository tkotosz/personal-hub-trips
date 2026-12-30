<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\CreateTrip\CreateTrip;
use App\Application\CreateTrip\Data\TripToCreate;
use App\Domain\Day;
use App\Domain\InvalidValue;
use App\Domain\Trip;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the CreateTrip use case (features/create_trip.feature). */
final class CreateTripContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly LastResult $last,
    ) {
    }

    #[Given('/^the trip "([^"]+)" from (\S+) to (\S+) in "([^"]+)"$/')]
    public function theTrip(string $name, string $from, string $to, string $zone): void
    {
        $this->make($name, $from, $to, $zone);
        Assert::isInstanceOf($this->last->value, Trip::class);
    }

    #[When('/^the owner makes the trip "([^"]*)" from (\S+) to (\S+) in "([^"]+)"$/')]
    public function theOwnerMakes(string $name, string $from, string $to, string $zone): void
    {
        $this->make($name, $from, $to, $zone);
    }

    #[Then('the trip has the days :days')]
    public function theTripHasTheDays(string $days): void
    {
        $trip = $this->last->value;
        Assert::isInstanceOf($trip, Trip::class);
        Assert::same(
            implode(', ', array_map(static fn (Day $day): string => $day->asString(), $trip->period->days)),
            $days,
        );
    }

    #[Then('/^it is refused: "([^"]+)" is (\S+)$/')]
    public function itIsRefused(string $field, string $code): void
    {
        $error = $this->last->value;
        Assert::isInstanceOf($error, InvalidValue::class);
        Assert::same([$error->field, $error->code], [$field, $code]);
    }

    private function make(string $name, string $from, string $to, string $zone): void
    {
        $made = $this->pipelines->run(CreateTrip::class, new TripToCreate($name, $from, $to, $zone));
        $this->last->value = $made;
        $this->open->trip = $made instanceof Trip ? $made : null;
    }
}
