<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ChangeDay\ChangeDay;
use App\Application\ChangeDay\Data\DayChange;
use App\Application\ChangeTrip\ChangeTrip;
use App\Application\ChangeTrip\Data\TripChange;
use App\Application\LeaveOutActivity\Data\ActivityToLeaveOut;
use App\Application\LeaveOutActivity\LeaveOutActivity;
use App\Application\RemoveTrip\Data\TripToRemove;
use App\Application\RemoveTrip\RemoveTrip;
use App\Domain\Trip;
use App\Infrastructure\InMemory\InMemoryActivities;
use Behat\Behat\Context\Context;
use Behat\Step\Then;
use Behat\Step\When;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ChangeTrip, ChangeDay, LeaveOutActivity and RemoveTrip use cases (features/change_trip.feature). */
final class ChangeTripContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly OpenTrip $open,
        private readonly LastResult $last,
        private readonly InMemoryActivities $activities,
    ) {
    }

    #[When('/^the owner calls the trip "([^"]+)"$/')]
    public function theOwnerCallsIt(string $name): void
    {
        $this->change(new TripChange($this->open->id(), name: $name));
    }

    #[When('/^the owner calls the trip "([^"]+)" and lets it end on (\S+)$/')]
    public function theOwnerCallsItAndEndsIt(string $name, string $to): void
    {
        $this->change(new TripChange($this->open->id(), name: $name, to: $to));
    }

    #[When('/^the owner lets the trip end on (\S+)$/')]
    public function theOwnerEndsIt(string $to): void
    {
        $this->change(new TripChange($this->open->id(), to: $to));
    }

    #[When('/^the owner moves the trip to the days from (\S+) to (\S+)$/')]
    public function theOwnerMovesItsDays(string $from, string $to): void
    {
        $this->change(new TripChange($this->open->id(), from: $from, to: $to));
    }

    #[When('the owner writes :text about the trip')]
    public function theOwnerWritesAboutIt(string $text): void
    {
        $this->change(new TripChange($this->open->id(), text: $text));
    }

    #[When('the owner moves the trip to the time zone :zone')]
    public function theOwnerMovesIt(string $zone): void
    {
        $this->change(new TripChange($this->open->id(), timeZone: $zone));
    }

    #[When('/^the owner calls day (\d+) "([^"]*)"$/')]
    public function theOwnerCallsADay(int $day, string $title): void
    {
        $this->changeDay(new DayChange($this->open->id(), $this->open->day($day), title: $title));
    }

    #[When('/^the owner calls day (\d+) a name of (\d+) characters$/')]
    public function theOwnerCallsADayTooMuch(int $day, int $characters): void
    {
        $this->theOwnerCallsADay($day, str_repeat('é', $characters));
    }

    #[When('/^the owner notes "([^"]*)" on day (\d+)$/')]
    public function theOwnerNotesOnADay(string $note, int $day): void
    {
        $this->changeDay(new DayChange($this->open->id(), $this->open->day($day), note: $note));
    }

    #[When('/^the owner notes "([^"]*)" on (\d{4}-\S+)$/')]
    public function theOwnerNotesOn(string $note, string $day): void
    {
        $this->changeDay(new DayChange($this->open->id(), $day, note: $note));
    }

    #[When('the owner leaves out :name')]
    public function theOwnerLeavesOut(string $name): void
    {
        $this->decide($name, true);
    }

    #[When('the owner puts :name back')]
    public function theOwnerPutsBack(string $name): void
    {
        $this->decide($name, false);
    }

    #[When('the owner removes the trip')]
    public function theOwnerRemovesIt(): void
    {
        $this->last->value = $this->pipelines->run(RemoveTrip::class, new TripToRemove($this->open->id()));
    }

    #[Then('/^the trip is called "([^"]+)"$/')]
    public function itIsCalled(string $name): void
    {
        Assert::same($this->open->page()->trip->name->asString(), $name);
    }

    #[Then('/^the trip is called "([^"]+)" and says "([^"]+)"$/')]
    public function itIsCalledAndSays(string $name, string $text): void
    {
        $this->itIsCalled($name);
        Assert::same($this->open->page()->trip->text->asString(), $text);
    }

    #[Then('/^day (\d+) says "([^"]+)"$/')]
    public function theDaySays(int $day, string $note): void
    {
        Assert::same($this->open->shownDay($day)->note->asString(), $note);
    }

    private function change(TripChange $change): void
    {
        $changed = $this->pipelines->run(ChangeTrip::class, $change);
        $this->last->value = $changed;
        // its days may be others now
        $this->open->trip = $changed instanceof Trip ? $changed : $this->open->trip;
    }

    private function changeDay(DayChange $change): void
    {
        $this->last->value = $this->pipelines->run(ChangeDay::class, $change);
    }

    private function decide(string $name, bool $leftOut): void
    {
        $activity = array_find($this->activities->activities, static fn ($activity): bool => $activity->name === $name);
        Assert::notNull($activity);
        $this->last->value = $this->pipelines->run(
            LeaveOutActivity::class,
            new ActivityToLeaveOut($this->open->id(), $activity->id->asString(), $leftOut),
        );
    }
}
