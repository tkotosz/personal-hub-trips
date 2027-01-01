<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\FindLake;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lakes;
use App\Domain\Lap;
use App\Infrastructure\InMemory\InMemoryActivities;
use LogicException;
use Webmozart\Assert\Assert;

/** The lakes of an invented owner, by their names. A change reaches the site as every change of theirs does. */
final readonly class OwnersLakes
{
    public function __construct(
        private Lakes $lakes,
        private FindLake $find,
        private InMemoryActivities $activities,
    ) {
    }

    public function named(string $name): Lake
    {
        return array_find($this->lakes->all(), static fn (Lake $lake): bool => $lake->name->asString() === $name)
            ?? throw new LogicException("There is no lake $name");
    }

    public function add(Lake $lake): void
    {
        $this->find->add($lake);
    }

    /** @param callable(Lake): Lake $change */
    public function change(Lake $lake, callable $change): void
    {
        Assert::isInstanceOf($this->find->change($lake->id->asString(), $change), Lake::class);
    }

    /**
     * Of every lake the ride was a lap around.
     *
     * @param callable(Lap): Lap $change
     */
    public function changeLap(string $ride, callable $change): void
    {
        $id = $this->ride($ride)->id;
        foreach ($this->lakes->all() as $lake) {
            foreach ($lake->laps as $lap) {
                if ($id->isIn($lap->activities)) {
                    $this->change($lake, static fn (Lake $lake): Lake => $lake->withLap($change($lap)));
                }
            }
        }
    }

    public function remove(string $name): void
    {
        $this->find->remove($this->named($name));
    }

    public function ride(string $name): Activity
    {
        return array_find(
            $this->activities->activities,
            static fn (Activity $ride): bool => $ride->name === $name,
        ) ?? throw new LogicException("There is no ride $name");
    }

    /** @return list<HubId> */
    public function ids(string ...$rides): array
    {
        return array_values(array_map(fn (string $ride): HubId => $this->ride($ride)->id, $rides));
    }
}
