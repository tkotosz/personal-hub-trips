<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\Span;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\Words;

/** A day of a trip, as its page shows it. */
final readonly class ShownDay
{
    /**
     * @param list<ShownActivity> $activities
     * @param list<Activity> $leftOut activities of the day that are not part of the trip
     * @param list<ShownPhoto> $photos
     */
    public function __construct(
        public Day $day,
        public Span $span,
        public Words $ownTitle,
        public Words $note,
        public array $activities,
        public array $leftOut,
        public array $photos,
        public int $photoCount,
        public bool $arePhotosChosen,
    ) {
    }

    /** The one that gives the day its name, sport and weather. */
    public function longest(): ?Activity
    {
        $longest = null;
        foreach ($this->activities as $shown) {
            if ($longest === null || $shown->activity->durationSeconds > $longest->durationSeconds) {
                $longest = $shown->activity;
            }
        }

        return $longest;
    }

    public function title(): ?string
    {
        return $this->ownTitle->orNull() ?? $this->longest()?->name;
    }

    public function distanceMeters(): float
    {
        return array_sum(array_map(
            static fn (ShownActivity $shown): float => $shown->activity->distanceMeters,
            $this->activities,
        ));
    }

    public function durationSeconds(): int
    {
        return array_sum(array_map(
            static fn (ShownActivity $shown): int => $shown->activity->durationSeconds,
            $this->activities,
        ));
    }

    public function elevationGainMeters(): float
    {
        return array_sum(array_map(
            static fn (ShownActivity $shown): float => $shown->activity->elevationGainMeters ?? 0.0,
            $this->activities,
        ));
    }

    /** @return list<TownReached> each once, in the order they were reached first */
    public function towns(): array
    {
        $towns = [];
        foreach ($this->activities as $shown) {
            foreach ($shown->activity->towns as $town) {
                $towns[$town->id] ??= $town;
            }
        }

        return array_values($towns);
    }

    /** @return list<SummitReached> each once, in the order they were reached first */
    public function summits(): array
    {
        $summits = [];
        foreach ($this->activities as $shown) {
            foreach ($shown->activity->summits as $summit) {
                $summits[$summit->id] ??= $summit;
            }
        }

        return array_values($summits);
    }
}
