<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Uuid;
use App\Infrastructure\RandomUuid;
use Turnout\Pipeline\DomainError;

/** The trips in memory: for the tests. */
final class InMemoryTrips implements Trips
{
    /** @var array<string, Trip> by id */
    private array $trips = [];

    public function __construct(
        private readonly InMemoryShares $shares = new InMemoryShares(),
        private readonly InMemorySite $site = new InMemorySite(),
    ) {
    }

    public function nextId(): Uuid
    {
        return RandomUuid::next();
    }

    public function all(): array
    {
        $trips = array_values($this->trips);
        usort($trips, static fn (Trip $a, Trip $b): int => [
            $b->period->first()->asString(),
            $b->createdAt,
            $b->id->asString(),
        ] <=> [
            $a->period->first()->asString(),
            $a->createdAt,
            $a->id->asString(),
        ]);

        return $trips;
    }

    public function of(Uuid $id): ?Trip
    {
        return $this->trips[$id->asString()] ?? null;
    }

    public function add(Trip $trip): void
    {
        $this->trips[$trip->id->asString()] = $trip;
    }

    public function change(Uuid $id, callable $change): Trip|DomainError
    {
        $trip = $this->of($id);
        if ($trip === null) {
            return new NoSuchTrip();
        }
        $changed = $change($trip);
        if ($changed instanceof Trip) {
            $this->add($changed);
            $this->shares->tripChanged($id);
            $this->site->changed($id);
        }

        return $changed;
    }

    public function remove(Uuid $id): void
    {
        unset($this->trips[$id->asString()]);
        $this->shares->end($id);
        $this->site->removed($id);
    }
}
