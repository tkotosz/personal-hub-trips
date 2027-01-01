<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use App\Domain\Uuid;
use Turnout\Pipeline\DomainError;

/** What the owner planned: for their trips, and the days off of a year. */
interface TripPlans
{
    /** @return list<PlannedTrip> the trips with a day in it, planned or not, the first one first */
    public function inYear(int $year): array;

    /** @return array<string, true> the trips something is planned for, by id */
    public function planned(): array;

    /** @return array<string, non-empty-list<PlannedTrip>> the outings on each trail, by its id, the first one first */
    public function onTrails(): array;

    /** @return TripPlan an empty one when nothing is planned for the trip */
    public function planOf(Uuid $trip): TripPlan;

    /**
     * Changes what is planned for a trip, one change after the other, and never while the trip itself changes. An error
     * changes nothing.
     *
     * @template E of DomainError
     * @param callable(Trip, TripPlan): (TripPlan|E) $change
     * @return Trip|E|NoSuchTrip the trip whose plan was changed
     */
    public function changePlan(Uuid $trip, callable $change): Trip|DomainError;

    /** @return array<string, string> of the sights of a trip, by name: WebP in Base64 */
    public function pictures(Uuid $trip): array;

    /** @return ?int null until the owner said so */
    public function daysOffIn(int $year): ?int;

    public function allowDaysOff(int $year, int $days): void;
}
