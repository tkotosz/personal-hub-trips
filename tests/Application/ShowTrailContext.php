<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowTrail\Data\OnTrail;
use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Domain\Activity;
use App\Domain\NoSuchTrail;
use App\Domain\Plan\PlannedTrip;
use App\Domain\StageProgress;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\TrailStamp;
use App\Domain\Trips;
use Behat\Behat\Context\Context;
use Behat\Gherkin\Node\TableNode;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use Webmozart\Assert\Assert;

/** The steps of the ShowTrail use case (features/show_trail.feature). */
final class ShowTrailContext implements Context
{
    public function __construct(private readonly OpenTrail $open, private readonly LastResult $last)
    {
    }

    #[Given('the owner opened the trail')]
    public function theOwnerOpened(): void
    {
        $this->open->look();
        $this->open->page();
    }

    #[When('the owner opens the trail')]
    public function theOwnerOpens(): void
    {
        $this->open->look();
    }

    #[Then('there is no such trail')]
    public function thereIsNone(): void
    {
        Assert::isInstanceOf($this->last->value, NoSuchTrail::class);
    }

    #[Then('/^the trail is "([^"]+)" and has (\d+) stages and (\d+) km$/')]
    public function theTrailIs(string $name, int $stages, int $km): void
    {
        $page = $this->open->page();
        Assert::same($page->trail->name->asString(), $name);
        Assert::count($page->line->stages, $stages);
        Assert::same((int) round($page->line->meters() / 1000), $km);
    }

    #[Then('/^the trail is (planned|ongoing|finished)$/')]
    public function theTrailIsSoFar(string $state): void
    {
        Assert::same(strtolower($this->open->page()->progress->state()->value), $state);
    }

    #[Then('the stages are :stages')]
    public function theStagesAre(string $stages): void
    {
        Assert::same(implode('; ', array_map(
            static fn (StageProgress $stage): string => "{$stage->stage->number} {$stage->stage->name->asString()}",
            $this->open->page()->progress->stages,
        )), $stages);
    }

    #[Then('/^the owner is asked about "([^"]+)" as likely ones, and about "([^"]+)"$/')]
    public function theOwnerIsAskedAbout(string $likely, string $others): void
    {
        $asked = $this->open->page()->asked;
        Assert::same(self::names(array_filter($asked, self::isLikely(...))), $likely);
        Assert::same(self::names(array_filter($asked, static fn (OnTrail $on): bool => !self::isLikely($on))), $others);
        Assert::same(self::names($asked), "$likely, $others");
    }

    #[Then('the owner is asked about :names, all likely ones')]
    public function theOwnerIsAskedAboutLikelyOnes(string $names): void
    {
        $asked = $this->open->page()->asked;
        Assert::same(self::names($asked), $names);
        Assert::allTrue(array_map(self::isLikely(...), $asked));
    }

    #[Then('the owner is asked about nothing')]
    public function theOwnerIsAskedNothing(): void
    {
        Assert::same($this->open->page()->asked, []);
    }

    #[Then('/^(\d+)% of "([^"]+)" was on the trail, (\d+) km of it$/')]
    public function itWasOnTheTrail(int $percent, string $name, int $km): void
    {
        $asked = array_find(
            $this->open->page()->asked,
            static fn (OnTrail $on): bool => $on->activity->name === $name,
        );
        Assert::notNull($asked);
        // within 150 meters of the trail counts as on it
        Assert::range(100 * $asked->passage->share, $percent - 1, $percent + 2);
        Assert::range($asked->passage->meters, 1000 * $km, 1000 * $km + 200);
    }

    #[Then('the outings are :names')]
    public function theOutingsAre(string $names): void
    {
        Assert::same(implode(', ', array_map(
            static fn (ShownOuting $outing): string => $outing->activity->name,
            $this->open->page()->outings,
        )), $names);
    }

    #[Then('these outings are planned:')]
    public function theseArePlanned(TableNode $expected): void
    {
        Assert::same(array_map(static fn (PlannedTrip $trip): array => [
            'name' => $trip->name->asString(),
            'from' => $trip->period->first()->asString(),
            'to' => $trip->period->last()->asString(),
            'stages' => implode(', ', $trip->head->fields['stages'] ?? []),
        ], $this->open->page()->planned), $expected->getHash());
    }

    #[Then('no outings are planned')]
    public function noneArePlanned(): void
    {
        Assert::same($this->open->page()->planned, []);
    }

    #[Then('/^"([^"]+)" was done on the trip "([^"]+)"$/')]
    public function itWasDoneOnTheTrip(string $name, string $trip, Trips $trips): void
    {
        $id = $this->open->outing($name)->trip;
        Assert::notNull($id);
        Assert::same($trips->of($id)?->name->asString(), $trip);
    }

    #[Then('there are no outings')]
    public function thereAreNoOutings(): void
    {
        Assert::same($this->open->page()->outings, []);
    }

    #[Then(':names was declined')]
    public function itWasDeclined(string $names): void
    {
        Assert::same(implode(', ', array_map(
            static fn (Activity $activity): string => $activity->name,
            $this->open->page()->declined,
        )), $names);
    }

    #[Then('/^(\d+) km of the trail are done$/')]
    public function soMuchIsDone(int $km): void
    {
        // an outing also does what lies within 150 meters of its two ends
        Assert::range($this->open->page()->progress->doneMeters(), 1000 * $km - 1, 1000 * $km + 300);
    }

    #[Then('/^of stage (\d+) the first half is done$/')]
    public function theFirstHalf(int $number): void
    {
        $stage = $this->open->page()->progress->stages[$number - 1];
        Assert::count($stage->parts(), 1);
        [$from, $to] = $stage->parts()[0];
        Assert::same($from, 0);
        Assert::range($to, 50, 52);
    }

    #[Then('/^(?:no stage is done|the stages done are "([^"]+)")$/')]
    public function theStagesDone(string $numbers = ''): void
    {
        $progress = $this->open->page()->progress;
        $done = array_filter($progress->stages, static fn (StageProgress $stage): bool => $stage->isDone());
        Assert::same(
            implode(', ', array_map(static fn (StageProgress $stage): int => $stage->stage->number, $done)),
            $numbers,
        );
        Assert::same($progress->doneStages(), count($done));
    }

    #[Then(':name was on the stages :numbers')]
    public function itWasOnTheStages(string $name, string $numbers): void
    {
        Assert::same(implode(', ', $this->open->outing($name)->stages), $numbers);
    }

    #[Then('/^"([^"]+)" was on (\d{4}-\d\d-\d\d)$/')]
    public function itWasOnTheDay(string $name, string $day): void
    {
        Assert::same($this->open->outing($name)->day->asString(), $day);
    }

    #[Then('the stamps are :stamps')]
    public function theStampsAre(string $stamps): void
    {
        $page = $this->open->page();
        Assert::same(implode(', ', array_map(
            static fn (int $number, TrailStamp $stamp): string
                => rtrim("{$stamp->name->asString()} {$page->stampedOn($number)?->asString()}"),
            array_keys($page->line->stamps),
            $page->line->stamps,
        )), $stamps);
    }

    #[Then(':name reached :towns and :summits')]
    public function itReached(string $name, string $towns, string $summits): void
    {
        $activity = $this->open->outing($name)->activity;
        Assert::same(
            implode(', ', array_map(static fn (TownReached $town): string => $town->name, $activity->towns)),
            $towns,
        );
        Assert::same(
            implode(', ', array_map(static fn (SummitReached $summit): string => $summit->name, $activity->summits)),
            $summits,
        );
    }

    #[Then('/^"([^"]+)" shows (\d+) of (\d+) photos$/')]
    public function itShowsSome(string $name, int $shown, int $all): void
    {
        $outing = $this->open->outing($name);
        Assert::count($outing->photos, $shown);
        Assert::same($outing->photoCount, $all);
    }

    #[Then('/^"([^"]+)" shows the photos after "([^"]+)" minutes$/')]
    public function itShows(string $name, string $minutes): void
    {
        $outing = $this->open->outing($name);
        $start = $outing->activity->startedAt->getTimestamp();
        Assert::same(implode(', ', array_map(
            static fn (TrailPhoto $photo): string
                => (string) intdiv($photo->photo->takenAt->getTimestamp() - $start, 60),
            $outing->photos,
        )), $minutes);
        Assert::true($outing->arePhotosChosen);
    }

    #[Then('/^the photos of "([^"]+)" are at "([^"]+)"$/')]
    public function thePhotosAreAt(string $name, string $places): void
    {
        $line = $this->open->page()->line;
        Assert::same(implode(', ', array_map(
            static fn (TrailPhoto $photo): string => $photo->point === null
                ? 'away'
                : 'km ' . (int) round($line->metersTo($photo->point) / 1000),
            $this->open->outing($name)->photos,
        )), $places);
    }

    #[Then('the trail has a cover')]
    public function itHasACover(): void
    {
        Assert::notNull($this->open->page()->cover);
    }

    #[Then('the trail has no cover')]
    public function itHasNoCover(): void
    {
        Assert::null($this->open->page()->cover);
    }

    private static function isLikely(OnTrail $on): bool
    {
        return $on->passage->isMostlyOnIt();
    }

    /** @param array<OnTrail> $asked */
    private static function names(array $asked): string
    {
        return implode(', ', array_map(static fn (OnTrail $on): string => $on->activity->name, $asked));
    }
}
