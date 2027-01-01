<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\AddLap\AddLap;
use App\Application\AddLap\Data\LapToAdd;
use App\Application\ChangeLap\ChangeLap;
use App\Application\ChangeLap\Data\LapChange;
use App\Application\ChooseLapPhotos\ChooseLapPhotos;
use App\Application\ChooseLapPhotos\Data\LapPhotos;
use App\Application\ShowLakes\Data\LakesQuery;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowLakes\ShowLakes;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Recording;
use App\Domain\TrackPoint;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Safe\DateTimeImmutable;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the AddLap, ChangeLap and ChooseLapPhotos use cases (features/change_laps.feature). */
final class ChangeLapsContext implements Context
{
    private const string NOT_THERE = '0198c2a0-0000-4000-8000-000000000009';
    /** The lap a scenario is about, when its ride is gone. */
    private ?string $lap = null;

    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $last,
        private readonly OpenLake $open,
        private readonly InMemoryActivities $activities,
        private readonly InMemoryPhotos $photos,
    ) {
    }

    #[Given('the owner opened the lake :lake')]
    public function theOwnerOpenedIt(string $lake): void
    {
        $this->pipelines->run(ShowLakes::class, new LakesQuery(
            $this->open->named($lake)->id->asString(),
            false,
            false,
        ));
        $this->lap = $this->open->lapOf('Around it')->id->asString();
    }

    #[Given('the recording of the lap :ride ended at :time')]
    public function itEndedAt(string $ride, string $time): void
    {
        $end = Recording::of([new TrackPoint(new DateTimeImmutable($time), null, null)]);
        $this->activities->activities = array_map(static fn (Activity $activity): Activity
            => $activity->name === $ride ? $activity->endingWith($end) : $activity, $this->activities->activities);
    }

    #[When('/^the owner says "([^"]+)" was (no|a) lap$/')]
    public function theOwnerSays(string $ride, string $what): void
    {
        $this->change($this->lapOf($ride, isLap: $what === 'a'));
    }

    #[When('the owner says the lap of only :ride was one after all')]
    public function theOwnerSaysOfOnlyThat(string $ride): void
    {
        $id = HubId::fromTrusted($this->open->ride($ride));
        foreach ($this->open->lake()->laps as $lap) {
            if ($lap->isOf([$id])) {
                $this->change(new LapChange($this->lake(), $lap->id->asString(), isLap: true));
            }
        }
    }

    #[When('the owner calls the lap :ride :title')]
    public function theOwnerCallsIt(string $ride, string $title): void
    {
        $this->change($this->lapOf($ride, title: $title));
    }

    #[When('the owner says :ride is no record because of :why')]
    public function theOwnerSaysWhy(string $ride, string $why): void
    {
        $this->change($this->lapOf($ride, why: $why));
    }

    #[When('/^the owner writes a whole book as the (title|reason) of "([^"]+)"$/')]
    public function theOwnerWritesABook(string $what, string $ride): void
    {
        $book = str_repeat('Fog ', 100);
        $this->change($what === 'title' ? $this->lapOf($ride, title: $book) : $this->lapOf($ride, why: $book));
    }

    #[When('the owner says a lap that is not there was none')]
    public function theOwnerSaysOfNone(): void
    {
        $this->change(new LapChange($this->lake(), self::NOT_THERE, isLap: false));
    }

    #[When('the owner says a lap around a lake that is not there was none')]
    public function theOwnerSaysOfNoLake(): void
    {
        $this->change(new LapChange(self::NOT_THERE, self::NOT_THERE, isLap: false));
    }

    #[When('the owner adds a lap around a lake that is not there')]
    public function theOwnerAddsToNoLake(): void
    {
        $this->last->value = $this->pipelines->run(AddLap::class, new LapToAdd(self::NOT_THERE, ['one']));
    }

    #[When('the owner chooses :photos of the lap :ride')]
    public function theOwnerChooses(string $photos, string $ride): void
    {
        $this->choose($this->lake(), $this->open->lapOf($ride)->id->asString(), $photos);
    }

    #[When('the owner chooses :photo of the lap that had it')]
    public function theOwnerChoosesOfOneThatIsGone(string $photo): void
    {
        $this->choose($this->lake(), $this->lap ?? throw new LogicException('There is no lap'), $photo);
    }

    #[When('the owner chooses photos of a lap that is not there')]
    public function theOwnerChoosesOfNone(): void
    {
        $this->choose($this->lake(), self::NOT_THERE, 'start');
    }

    #[When('the owner chooses photos of a lap around a lake that is not there')]
    public function theOwnerChoosesOfNoLake(): void
    {
        $this->choose(self::NOT_THERE, self::NOT_THERE, 'start');
    }

    #[Then('the lap :ride was added by hand')]
    public function itWasAddedByHand(string $ride): void
    {
        Assert::true($this->open->lapOf($ride)->isByHand);
    }

    #[Then('the lap :ride is no record because of :why')]
    public function itIsNoRecord(string $ride, string $why): void
    {
        Assert::same($this->open->lapOf($ride)->notFastest->asString(), $why);
    }

    #[Then('the lap :name shows :photos')]
    public function itShows(string $name, string $photos): void
    {
        Assert::isInstanceOf($this->last->value, ShownLakes::class);
        $shown = [];
        foreach ($this->last->value->lakes[0]->laps as $lap) {
            if ($lap->drawn->name() === $name) {
                $shown = array_map(static fn (ShownPhoto $photo) => $photo->photo->id->asString(), $lap->photos);
            }
        }
        Assert::same(implode(', ', $shown), $photos);
    }

    #[Then('the photos kept of :ride are :photos')]
    public function thePhotosKeptAre(string $ride, string $photos): void
    {
        $kept = $this->open->lapOf($ride)->photos;
        Assert::same(implode(', ', array_map(
            static fn (HubId $id): string => $id->asString(),
            $kept->photos ?? [],
        )), $photos);
        Assert::same($kept === null, $photos === '', 'a lap without photos is as one nobody chose any for');
    }

    #[Then('large pictures of :photos are asked for')]
    public function largePicturesAreAskedFor(string $photos): void
    {
        Assert::same(implode(', ', $this->photos->wanted), $photos);
    }

    private function lake(): string
    {
        return $this->open->lake()->id->asString();
    }

    private function lapOf(string $ride, ?bool $isLap = null, ?string $title = null, ?string $why = null): LapChange
    {
        return new LapChange($this->lake(), $this->open->lapOf($ride)->id->asString(), $isLap, $title, $why);
    }

    private function change(LapChange $change): void
    {
        $this->last->value = $this->pipelines->run(ChangeLap::class, $change);
    }

    private function choose(string $lake, string $lap, string $photos): void
    {
        $this->last->value = $this->pipelines->run(
            ChooseLapPhotos::class,
            new LapPhotos($lake, $lap, $photos === '' ? [] : explode(', ', $photos)),
        );
    }
}
