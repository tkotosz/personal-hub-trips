<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowLakes\Data\LakesQuery;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\ShowLakes\ReadModel\ShownLap;
use App\Application\ShowLakes\ShowLakes;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Domain\NoSuchLake;
use App\Domain\Photo;
use App\Domain\PickedPhotos;
use App\Infrastructure\InMemory\InMemoryActivities;
use App\Infrastructure\InMemory\InMemoryPhotos;
use App\Tests\Support\InventedLake;
use Behat\Behat\Context\Context;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The steps of the ShowLakes use case (features/show_lakes.feature). */
final class ShowLakesContext implements Context
{
    public function __construct(
        private readonly Pipelines $pipelines,
        private readonly LastResult $last,
        private readonly Lakes $lakes,
        private readonly InMemoryActivities $activities,
        private readonly InMemoryPhotos $photos,
    ) {
    }

    #[Given('the lake :name, :km km around')]
    public function theLake(string $name, int $km): void
    {
        $this->lakes->add(InventedLake::named($name, 1000 * $km));
    }

    #[Given(':ride was a lap around :lake')]
    public function itWasALap(string $ride, string $lake): void
    {
        $this->put($lake, InventedLake::lap($this->ride($ride)->id->asString()));
    }

    #[Given('the owner said that :ride was no lap around :lake')]
    public function itWasNone(string $ride, string $lake): void
    {
        $this->put($lake, InventedLake::leftOut($this->ride($ride)->id->asString()));
    }

    #[Given('the hub no longer has :ride')]
    public function itIsGone(string $ride): void
    {
        $this->activities->activities = array_values(array_filter(
            $this->activities->activities,
            static fn (Activity $activity): bool => $activity->name !== $ride,
        ));
    }

    #[Given(':count photos were taken on :ride, and the owner chose the first of them')]
    public function photosWereTaken(int $count, string $ride): void
    {
        $activity = $this->ride($ride);
        for ($i = 1; $i <= $count; $i++) {
            $id = HubId::fromTrusted("photo-$i");
            $this->photos->photos["photo-$i"] = new Photo(
                $id,
                $activity->startedAt->modify("+$i minutes"),
                false,
                null,
                400,
                300,
            );
        }
        $chosen = PickedPhotos::chosen([HubId::fromTrusted('photo-1')]);
        Assert::isInstanceOf($chosen, PickedPhotos::class);
        foreach ($this->lakes->all() as $lake) {
            foreach ($lake->laps as $lap) {
                if ($activity->id->isIn($lap->activities)) {
                    $this->lakes->change($lake->id, static fn (Lake $lake): Lake
                        => $lake->withLap($lap->showing($chosen)));
                }
            }
        }
    }

    #[When('the owner opens the list of the lakes')]
    public function theOwnerOpensTheList(): void
    {
        $this->last->value = $this->pipelines->run(ShowLakes::class, new LakesQuery(null, false, false));
    }

    #[When('/^the owner opens the lake "([^"]+)"( with its photos)?$/')]
    public function theOwnerOpensTheLake(string $name, string $withPhotos = ''): void
    {
        $with = $withPhotos !== '';
        $this->last->value = $this->pipelines->run(ShowLakes::class, new LakesQuery(
            $this->find($name)?->id->asString() ?? 'no id',
            $with,
            $with,
        ));
    }

    #[Then('the owner sees the lakes :lakes')]
    public function theOwnerSees(string $lakes): void
    {
        Assert::same(implode(', ', array_map(
            static fn (ShownLake $lake): string => "{$lake->lake->name->asString()} {$lake->drawn->sums->count}",
            $this->shown()->lakes,
        )), $lakes);
    }

    #[Then('the list is not on the site')]
    public function itIsNotOnTheSite(): void
    {
        Assert::false($this->shown()->list->isOn);
    }

    #[Then('the owner sees the laps :laps, and :leftOut left out')]
    public function theOwnerSeesTheLaps(string $laps, string $leftOut): void
    {
        Assert::same(self::names($this->lake()->laps), $laps);
        Assert::same(self::names($this->lake()->leftOut), $leftOut);
    }

    #[Then('the owner sees that :lap is not on the site')]
    public function theOwnerSeesThatItIsNot(string $lap): void
    {
        Assert::true($this->lap($lap)->drawn->found->isOffSite());
    }

    #[Then('the fastest lap is :name')]
    public function theFastestIs(string $name): void
    {
        Assert::same(self::names(array_values(array_filter(
            $this->lake()->laps,
            static fn (ShownLap $lap): bool => $lap->drawn->isFastest,
        ))), $name);
    }

    #[Then(':lap has :count photos, and nobody knows of how many')]
    public function itHasPhotos(string $lap, int $count): void
    {
        Assert::count($this->lap($lap)->photos, $count);
        Assert::null($this->lap($lap)->photoCount);
    }

    #[Then(':lap has :count photo of :all')]
    public function itHasPhotosOf(string $lap, int $count, int $all): void
    {
        Assert::count($this->lap($lap)->photos, $count);
        Assert::count($this->lake()->photos(), $count);
        Assert::same($this->lap($lap)->photoCount, $all);
    }

    #[Then('there is no such lake')]
    public function thereIsNone(): void
    {
        Assert::isInstanceOf($this->last->value, NoSuchLake::class);
    }

    private function put(string $lake, Lap $lap): void
    {
        $found = $this->find($lake) ?? throw new LogicException("There is no lake $lake");
        $this->lakes->change($found->id, static fn (Lake $lake): Lake => $lake->withLap($lap));
    }

    private function find(string $name): ?Lake
    {
        return array_find($this->lakes->all(), static fn (Lake $lake): bool => $lake->name->asString() === $name);
    }

    private function ride(string $name): Activity
    {
        return array_find(
            $this->activities->activities,
            static fn (Activity $activity): bool => $activity->name === $name,
        ) ?? throw new LogicException("There is no activity $name");
    }

    private function shown(): ShownLakes
    {
        Assert::isInstanceOf($this->last->value, ShownLakes::class);

        return $this->last->value;
    }

    private function lake(): ShownLake
    {
        Assert::count($this->shown()->lakes, 1);

        return $this->shown()->lakes[0];
    }

    private function lap(string $name): ShownLap
    {
        return array_find(
            $this->lake()->laps,
            static fn (ShownLap $lap): bool => $lap->drawn->name() === $name,
        ) ?? throw new LogicException("There is no lap $name");
    }

    /** @param list<ShownLap> $laps */
    private static function names(array $laps): string
    {
        return implode(', ', array_map(static fn (ShownLap $lap): string => $lap->drawn->name(), $laps));
    }
}
