<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A lake worth riding around, and what was decided about its laps. How far and how long they were is asked each time
 * (`DrawnLake`).
 */
final readonly class Lake
{
    /**
     * @param int $loopMeters how long the way around is said to be
     * @param bool $hasPage whether its laps are a thing of their own, with a card and a page on the site
     * @param ?HubId $spot the place to visit it is, in the service explore
     * @param list<string> $outline closed encoded lines (`EncodedLine`): the water its loop goes around
     * @param list<string> $way encoded lines: the way suggested; none when there is no suggestion
     * @param list<Lap> $laps in no order, also those the owner said were none
     */
    public function __construct(
        public Uuid $id,
        public Name $name,
        public int $loopMeters,
        public TimeZone $zone,
        public Words $text,
        public bool $hasPage,
        public ?HubId $spot,
        public array $outline,
        public array $way,
        public DateTimeImmutable $createdAt,
        public array $laps = [],
    ) {
    }

    /** Whether what was a lap around the one is one around the other: the water, the length and the clocks are the same. */
    public function hasLoopOf(self $other): bool
    {
        return $this->outline === $other->outline && $this->loopMeters === $other->loopMeters
            && $this->zone->equals($other->zone);
    }

    /**
     * @param list<Activity> $activities
     * @return list<Activity> those that are in none of its laps, also in none the owner said no to
     */
    public function notInALap(array $activities): array
    {
        $taken = [];
        foreach ($this->laps as $lap) {
            foreach ($lap->activities as $id) {
                $taken[$id->asString()] = true;
            }
        }

        return array_values(array_filter(
            $activities,
            static fn (Activity $activity): bool => !isset($taken[$activity->id->asString()]),
        ));
    }

    /** Whether another lap that counts has one of its rides: each counts once. */
    public function hasCountedARideOf(Lap $lap): bool
    {
        return array_any($this->laps, static fn (Lap $other): bool => $other->isLap && !$other->id->equals($lap->id)
            && array_any($other->activities, static fn (HubId $id): bool => $id->isIn($lap->activities)));
    }

    /** With another lap, or with what was decided about one of its own. */
    public function withLap(Lap $lap): self
    {
        $laps = array_values(array_filter($this->laps, static fn (Lap $known): bool => !$known->id->equals($lap->id)));

        return $this->withLaps([...$laps, $lap]);
    }

    /** @param list<Lap> $laps in place of its own */
    public function withLaps(array $laps): self
    {
        return clone($this, ['laps' => $laps]);
    }
}
