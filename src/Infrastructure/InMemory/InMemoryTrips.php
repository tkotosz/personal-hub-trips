<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\NoSuchTrip;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Plan\PublicPlan;
use App\Domain\Plan\TripPlan;
use App\Domain\Plan\TripPlans;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Uuid;
use App\Infrastructure\RandomUuid;
use Turnout\Pipeline\DomainError;

/** The trips and what is planned for them in memory: for the tests. */
final class InMemoryTrips implements Trips, TripPlans
{
    /** @var array<string, Trip> by id */
    private array $trips = [];
    /** @var array<string, TripPlan> by the trip's id */
    private array $plans = [];
    /** @var array<string, array<string, string>> WebP in Base64 by name, by the trip's id */
    private array $pictures = [];
    /** @var array<int, int> by year */
    private array $daysOff = [];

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

    public function add(Trip $trip, ?TripPlan $plan = null): void
    {
        $this->trips[$trip->id->asString()] = $trip;
        if ($plan !== null) {
            $this->keep($trip, $plan);
        }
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
            $this->follow($changed);
        }

        return $changed;
    }

    public function remove(Uuid $id): void
    {
        unset(
            $this->trips[$id->asString()],
            $this->plans[$id->asString()],
            $this->pictures[$id->asString()],
            $this->site->plans[$id->asString()],
        );
        $this->shares->end($id);
        $this->site->removed($id);
    }

    public function inYear(int $year): array
    {
        $planned = [];
        foreach (array_reverse($this->all()) as $trip) {
            $years = array_map(intval(...), [$trip->period->first()->asString(), $trip->period->last()->asString()]);
            if ($years[0] <= $year && $years[1] >= $year) {
                $planned[] = PlannedTrip::of($trip, $this->planOf($trip->id));
            }
        }

        return $planned;
    }

    public function planned(): array
    {
        return array_fill_keys(array_keys($this->plans), true);
    }

    public function onTrails(): array
    {
        $onTrails = [];
        foreach (array_reverse($this->all()) as $trip) {
            $planned = PlannedTrip::of($trip, $this->planOf($trip->id));
            if ($planned->trailId() !== null) {
                $onTrails[$planned->trailId()][] = $planned;
            }
        }

        return $onTrails;
    }

    public function planOf(Uuid $trip): TripPlan
    {
        return $this->plans[$trip->asString()] ?? TripPlan::none();
    }

    public function changePlan(Uuid $trip, callable $change): Trip|DomainError
    {
        $known = $this->of($trip);
        if ($known === null) {
            return new NoSuchTrip();
        }
        $plan = $change($known, $this->planOf($trip));
        if (!$plan instanceof TripPlan) {
            return $plan;
        }
        $this->keep($known, $plan);
        $this->shares->tripChanged($trip);

        return $known;
    }

    public function pictures(Uuid $trip): array
    {
        return $this->pictures[$trip->asString()] ?? [];
    }

    public function daysOffIn(int $year): ?int
    {
        return $this->daysOff[$year] ?? null;
    }

    public function allowDaysOff(int $year, int $days): void
    {
        $this->daysOff[$year] = $days;
    }

    /** As a store would: the days come back without the pictures given with them, which are kept beside them. */
    private function keep(Trip $trip, TripPlan $plan): void
    {
        $id = $trip->id->asString();
        $pictures = $this->pictures($trip->id);
        $days = $names = [];
        foreach ($plan->days as $number => $day) {
            $pictures = [...$pictures, ...$day->newPictures];
            $names = [...$names, ...$day->pictures()];
            $days[$number] = PlanDay::fromStore($number, $day->version, $day->fields);
        }
        $this->pictures[$id] = array_intersect_key($pictures, array_flip($names));
        $this->plans[$id] = new TripPlan($plan->head, $days);
        $this->follow($trip);
    }

    private function follow(Trip $trip): void
    {
        $this->site->plans[$trip->id->asString()] = PublicPlan::of(PlannedTrip::of($trip, $this->planOf($trip->id)));
    }
}
