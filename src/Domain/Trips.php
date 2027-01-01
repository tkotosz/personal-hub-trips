<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Plan\TripPlan;
use Turnout\Pipeline\DomainError;

/** The trips the owner made. */
interface Trips
{
    /** One that was never used: for a new trip. */
    public function nextId(): Uuid;

    /** @return list<Trip> the one that began last first */
    public function all(): array;

    public function of(Uuid $id): ?Trip;

    /** @param ?TripPlan $plan what is planned for it from the start; both are kept, or neither */
    public function add(Trip $trip, ?TripPlan $plan = null): void;

    /**
     * Changes a trip, one change after the other: two at once would each keep what they knew of the trip, and the
     * later one undo the earlier. An error changes nothing.
     *
     * @template R of Trip|DomainError
     * @param callable(Trip): R $change
     * @return R|NoSuchTrip
     */
    public function change(Uuid $id, callable $change): Trip|DomainError;

    public function remove(Uuid $id): void;
}
