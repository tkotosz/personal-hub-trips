<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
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
     * @param ?HubId $main the one the owner chose as the large one, also while it is not among the photos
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
        public ?HubId $main,
    ) {
    }

    /** @param array<string, string> $thumbnails by the photo's id */
    public function withThumbnails(array $thumbnails): self
    {
        return clone($this, ['photos' => array_map(
            static fn (ShownPhoto $photo): ShownPhoto => $photo->withThumbnail($thumbnails),
            $this->photos,
        )]);
    }

    /** The large one, chosen by the owner. */
    public function mainPhoto(): ?ShownPhoto
    {
        return array_find(
            $this->photos,
            fn (ShownPhoto $photo): bool => $this->main?->equals($photo->photo->id) === true,
        );
    }

    /** The one that went the farthest gives the day its name, sport and weather: a slow walk in the evening does not. */
    public function longest(): ?Activity
    {
        $longest = null;
        foreach ($this->activities as $shown) {
            if ($longest === null || self::length($shown->activity) > self::length($longest)) {
                $longest = $shown->activity;
            }
        }

        return $longest;
    }

    /** @return array{float, int} the time decides between two as far, such as two without a distance */
    private static function length(Activity $activity): array
    {
        return [$activity->distanceMeters, $activity->durationSeconds];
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

    public function elevationLossMeters(): ?float
    {
        return ShownActivity::lossOf($this->activities);
    }

    /**
     * How far along the day's way a photo was taken, all its activities one after the other, in whole meters.
     *
     * @return ?float null where nobody knows, also when it was on the way of an activity that is not shown
     */
    public function alongMeters(ShownPhoto $photo): ?float
    {
        $before = 0.0;
        foreach ($this->activities as $shown) {
            $meters = $shown->activity->distanceMeters;
            if ($photo->onWay?->activity->equals($shown->activity->id) === true) {
                return round($before + $photo->onWay->share * $meters);
            }
            $before += $meters;
        }

        return null;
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
