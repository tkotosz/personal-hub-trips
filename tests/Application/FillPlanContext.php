<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FillPlan\Data\PlanToFill;
use App\Application\FillPlan\FillPlan;
use App\Domain\Trip;
use App\Domain\Trips;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\PyStringNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the FillPlan use case (features/fill_plan.feature). */
final class FillPlanContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly LastResult $last,
        private readonly Trips $trips,
    ) {
    }

    #[Given('this document made a trip:')]
    public function thisDocumentMade(PyStringNode $document): void
    {
        $this->fill($document, null);
        Assert::isInstanceOf($this->last->value, Trip::class);
    }

    #[When('a trip is made from the document:')]
    public function aTripIsMade(PyStringNode $document): void
    {
        $this->fill($document, null);
    }

    #[When('the trip is filled in from the document:')]
    public function theTripIsFilledIn(PyStringNode $document): void
    {
        $this->fill($document, $this->open->id());
    }

    #[When('the trip is filled in again from the document:')]
    public function theTripIsFilledInAgain(PyStringNode $document): void
    {
        $this->fill($document, $this->open->id(), isAgain: true);
    }

    #[Then('there is the trip :name from :from to :to')]
    public function thereIsTheTrip(string $name, string $from, string $to): void
    {
        $trip = $this->open->trip();
        Assert::eq($this->trips->all(), [$trip]);
        Assert::same(
            [$trip->name->asString(), $trip->period->first()->asString(), $trip->period->last()->asString()],
            [$name, $from, $to],
        );
    }

    #[Then('no trip was made')]
    public function noTripWasMade(): void
    {
        Assert::same($this->trips->all(), []);
    }

    private function fill(PyStringNode $document, ?string $trip, bool $isAgain = false): void
    {
        $this->last->value = $this->pipelines->run(
            FillPlan::class,
            new PlanToFill(OpenPlan::value($document->getRaw()), $trip, $isAgain),
        );
        if ($this->last->value instanceof Trip) {
            $this->open->trip = $this->last->value;
        }
    }
}
