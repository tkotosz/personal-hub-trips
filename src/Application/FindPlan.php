<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Files;
use App\Domain\NoSuchTrip;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\Plan\TripPlans;
use App\Domain\TrailFiles;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Uuid;

/**
 * What is planned for the trip an id is of, to change it. Guests and visitors see nothing of it on the trip's pages, so
 * these stay as they are.
 */
final readonly class FindPlan
{
    public function __construct(
        private Trips $trips,
        private TripPlans $plans,
        private TrailFiles $ways,
        private Files $files,
    ) {
    }

    /** @param callable(Trip, TripPlan): (TripPlan|PlanMistakes) $change */
    public function change(string $id, callable $change): Trip|PlanMistakes|NoSuchTrip
    {
        $id = Uuid::from($id);

        return $id instanceof Uuid ? $this->plans->changePlan($id, $change) : new NoSuchTrip();
    }

    /**
     * With what was given, which may have new files. All of it is read first; then the files are put into the hub,
     * before the trip is locked; then it is read again and kept.
     *
     * @param callable(Trip, TripPlan, GivenFiles): (TripPlan|PlanMistakes) $read
     */
    public function changeAsGiven(string $id, callable $read): Trip|PlanMistakes|NoSuchTrip
    {
        $uuid = Uuid::from($id);
        $trip = $uuid instanceof Uuid ? $this->trips->of($uuid) : null;
        if ($trip === null) {
            return new NoSuchTrip();
        }
        $files = $this->givenFiles();
        $plan = $read($trip, $this->plans->planOf($trip->id), $files);
        if ($plan instanceof PlanMistakes) {
            return $plan;
        }
        $files->put($trip->id);

        return $this->change($id, static fn (Trip $trip, TripPlan $plan): TripPlan|PlanMistakes
            => $read($trip, $plan, $files));
    }

    /** Within a change of the trip to other dates: its days off were approved for those it had. */
    public function forgetApproval(Uuid $trip): void
    {
        $head = $this->plans->planOf($trip)->head;
        if ($head->fields['daysOff'] !== [] && $head->fields['areDaysOffApproved']) {
            $this->plans->changePlan($trip, static fn (Trip $trip, TripPlan $plan): TripPlan
                => $plan->under($plan->head->unapproved()));
        }
    }

    public function givenFiles(): GivenFiles
    {
        return new GivenFiles($this->ways, $this->files);
    }

    /** What is wrong when a trip has no day of that number. */
    public static function noSuchDay(Trip $trip, int $number): ?PlanMistakes
    {
        $days = count($trip->period->days);

        return $number >= 1 && $number <= $days
            ? null
            : PlanMistakes::one(['number'], 'NOT_FOUND', "The trip has the days 1 to $days.");
    }
}
