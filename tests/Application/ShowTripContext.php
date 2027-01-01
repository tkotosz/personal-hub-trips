<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\Activity;
use App\Domain\NoSuchTrip;
use App\Domain\Recording;
use App\Domain\TownReached;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Safe\DateTimeImmutable;
use Webmozart\Assert\Assert;

/** The steps of the ShowTrip use case (features/show_trip.feature). */
final class ShowTripContext implements Context
{
    public function __construct(private readonly OpenTrip $open, private readonly LastResult $last)
    {
    }

    #[Given('the owner opened the trip')]
    public function theOwnerOpened(): void
    {
        $this->open->look();
        $this->open->page();
    }

    #[When('the owner opens the trip')]
    public function theOwnerOpens(): void
    {
        $this->open->look();
    }

    #[Then('there is no such trip')]
    public function thereIsNone(): void
    {
        Assert::isInstanceOf($this->last->value, NoSuchTrip::class);
    }

    #[Then('/^day (\d+) has the activities "([^"]+)"$/')]
    public function theDayHas(int $day, string $names): void
    {
        Assert::same(implode(', ', array_map(
            static fn (ShownActivity $shown): string => $shown->activity->name,
            $this->open->shownDay($day)->activities,
        )), $names);
    }

    #[Then('/^day (\d+) has no activities$/')]
    public function theDayHasNone(int $day): void
    {
        Assert::same($this->open->shownDay($day)->activities, []);
    }

    #[Then('/^day (\d+) left out (?:nothing|"([^"]+)")$/')]
    public function theDayLeftOut(int $day, string $names = ''): void
    {
        Assert::same(implode(', ', array_map(
            static fn (Activity $activity): string => $activity->name,
            $this->open->shownDay($day)->leftOut,
        )), $names);
    }

    #[Then('/^day (\d+) is from "([^"]+)" to "([^"]+)"$/')]
    public function theDayIsFrom(int $day, string $from, string $to): void
    {
        $span = $this->open->shownDay($day)->span;
        Assert::eq($span->from, new DateTimeImmutable($from));
        Assert::eq($span->to, new DateTimeImmutable($to));
    }

    #[Then('/^day (\d+) is called "([^"]+)" and is a day of (\S+)$/')]
    public function theDayIsCalled(int $day, string $title, string $sport): void
    {
        Assert::same($this->open->shownDay($day)->title(), $title);
        Assert::same($this->open->shownDay($day)->longest()?->sport, $sport);
    }

    #[Then('/^day (\d+) has no title and no weather$/')]
    public function theDayHasNoTitle(int $day): void
    {
        Assert::null($this->open->shownDay($day)->title());
        Assert::null($this->open->shownDay($day)->longest()?->weather);
    }

    #[Then('/^day (\d+) had (\d+) degrees$/')]
    public function theDayHad(int $day, int $degrees): void
    {
        Assert::same($this->open->shownDay($day)->longest()?->weather?->temperatureCelsius, (float) $degrees);
    }

    #[Then('/^day (\d+) has ([\d.]+) km, (\d+) minutes and (\d+) m of climbing$/')]
    public function theDayAddsUp(int $day, float $km, int $minutes, int $climb): void
    {
        $shown = $this->open->shownDay($day);
        Assert::same(
            [$shown->distanceMeters(), $shown->durationSeconds(), $shown->elevationGainMeters()],
            [1000 * $km, 60 * $minutes, (float) $climb],
        );
    }

    #[Then('/^the trip has ([\d.]+) km, (\d+) minutes and (\d+) m of climbing$/')]
    public function theTripAddsUp(float $km, int $minutes, int $climb): void
    {
        $page = $this->open->page();
        Assert::same(
            [$page->distanceMeters(), $page->durationSeconds(), $page->elevationGainMeters()],
            [1000 * $km, 60 * $minutes, (float) $climb],
        );
    }

    #[Then('/^day (\d+) went (\d+) m down$/')]
    public function theDayWentDown(int $day, int $meters): void
    {
        Assert::same($this->open->shownDay($day)->elevationLossMeters(), (float) $meters);
    }

    #[Then('/^nobody knows how far down day (\d+) went$/')]
    public function theDayDoesNotSay(int $day): void
    {
        Assert::null($this->open->shownDay($day)->elevationLossMeters());
    }

    #[Then('/^the trip went (\d+) m down$/')]
    public function theTripWentDown(int $meters): void
    {
        Assert::same($this->open->page()->elevationLossMeters(), (float) $meters);
    }

    #[Then('nobody knows how far down the trip went')]
    public function theTripDoesNotSay(): void
    {
        Assert::null($this->open->page()->elevationLossMeters());
    }

    #[Then('/^day (\d+) went through "([^"]+)"$/')]
    public function theDayWentThrough(int $day, string $names): void
    {
        Assert::same(implode(', ', array_map(
            static fn (TownReached $town): string => $town->name,
            $this->open->shownDay($day)->towns(),
        )), $names);
    }

    #[Then('/^the trip has (\d+) new towns and (\d+) new summit$/')]
    public function theTripHasNew(int $towns, int $summits): void
    {
        Assert::same([$this->open->page()->newTowns(), $this->open->page()->newSummits()], [$towns, $summits]);
    }

    #[Then('/^day (\d+) shows (\d+) of (\d+) photos$/')]
    public function theDayShowsSome(int $day, int $shown, int $all): void
    {
        Assert::count($this->open->shownDay($day)->photos, $shown);
        Assert::same($this->open->shownDay($day)->photoCount, $all);
    }

    #[Then('/^day (\d+) shows the photos of "([^"]+)"$/')]
    public function theDayShows(int $day, string $times): void
    {
        Assert::same(
            implode(', ', array_map($this->open->timeOf(...), $this->open->shownDay($day)->photos)),
            $times,
        );
    }

    #[Then('large pictures are made of them')]
    public function largePicturesAreMade(InMemoryPhotos $photos): void
    {
        $shown = array_merge(...array_map(static fn ($day): array => $day->photos, $this->open->page()->days));
        Assert::same(
            $photos->wanted,
            array_map(static fn (ShownPhoto $photo): string => $photo->photo->id->asString(), $shown),
        );
    }

    #[Then('/^the photo of "([^"]+)" is on the map at (\d+), (\d+)$/')]
    public function thePhotoIsAt(string $time, int $latitude, int $longitude): void
    {
        $place = $this->open->photoOf($time)->place;
        Assert::same([$place?->latitude, $place?->longitude], [(float) $latitude, (float) $longitude]);
    }

    #[Then('the photo of :time is not on the map')]
    public function thePhotoIsNowhere(string $time): void
    {
        Assert::null($this->open->photoOf($time)->place);
    }

    #[Then(':name is shown with its heights')]
    public function withHeights(string $name): void
    {
        Assert::count($this->shown($name)->heights, 100);
    }

    #[Then(':name is shown with more heights')]
    public function withMoreHeights(string $name): void
    {
        Assert::count($this->shown($name)->heights, Recording::HEIGHTS);
    }

    #[Then(':name is shown without its heights')]
    public function withoutHeights(string $name): void
    {
        Assert::same($this->shown($name)->heights, []);
    }

    #[Then('its recording was read once')]
    public function readOnce(InMemoryActivities $activities): void
    {
        Assert::count($activities->read, 1);
    }

    #[Then('/^"([^"]+)" ended at "([^"]+)"$/')]
    public function itEndedAt(string $name, string $time): void
    {
        Assert::eq($this->shown($name)->activity->endedAt, new DateTimeImmutable($time));
    }

    #[Then('nobody knows when :name ended')]
    public function nobodyKnowsItsEnd(string $name): void
    {
        Assert::null($this->shown($name)->activity->endedAt);
    }

    #[Then('/^the photo of "([^"]+)" was taken after ([\d.]+) km$/')]
    public function thePhotoWasTakenAfter(string $time, float $km): void
    {
        Assert::same($this->open->shownDay(1)->alongMeters($this->open->photoOf($time)), 1000 * $km);
    }

    #[Then('nobody knows how far along the photo of :time was taken')]
    public function thePhotoIsNotAlong(string $time): void
    {
        Assert::null($this->open->shownDay(1)->alongMeters($this->open->photoOf($time)));
    }

    private function shown(string $name): ShownActivity
    {
        $shown = array_find(
            $this->open->shownDay(1)->activities,
            static fn (ShownActivity $shown): bool => $shown->activity->name === $name,
        );
        Assert::notNull($shown);

        return $shown;
    }
}
