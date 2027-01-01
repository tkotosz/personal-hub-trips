<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\Day;
use App\Domain\Name;
use App\Domain\Period;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Uuid;
use DateTimeImmutable;

/** A trip as a year shows it: what is planned for it as a whole, and the sums of its days. */
final readonly class PlannedTrip
{
    /**
     * @param ?PlanHead $head null: nothing is planned for it
     * @param list<PlanSums> $days those of its days something is planned for, the first one first
     */
    public function __construct(
        public Uuid $id,
        public Name $name,
        public Period $period,
        public TimeZone $zone,
        public ?PlanHead $head,
        public array $days,
    ) {
    }

    public static function of(Trip $trip, TripPlan $plan): self
    {
        $sums = [];
        for ($number = 1; $number <= count($trip->period->days); $number++) {
            if (isset($plan->days[$number])) {
                $sums[] = $plan->days[$number]->sums();
            }
        }

        return new self($trip->id, $trip->name, $trip->period, $trip->zone, $plan->isNew ? null : $plan->head, $sums);
    }

    /** The trail it is an outing on. */
    public function trailId(): ?string
    {
        return $this->head?->fields['trailId'];
    }

    /** Whether that was on one of its days, by the clocks there. */
    public function has(DateTimeImmutable $time): bool
    {
        return $this->period->has(Day::of($time, $this->zone));
    }

    public function rideDays(): int
    {
        return count(array_filter($this->days, static fn (PlanSums $day): bool => $day->isRide));
    }

    public function meters(): int
    {
        return array_sum(array_map(static fn (PlanSums $day): int => $day->meters, $this->days));
    }

    public function climbMeters(): int
    {
        return array_sum(array_map(static fn (PlanSums $day): int => $day->climbMeters, $this->days));
    }

    /** @return list<string> simplified lines, encoded */
    public function outline(): array
    {
        return array_values(array_filter(
            array_map(static fn (PlanSums $day): ?string => $day->outline, $this->days),
            static fn (?string $line): bool => $line !== null,
        ));
    }
}
