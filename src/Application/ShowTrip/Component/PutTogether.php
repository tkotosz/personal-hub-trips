<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\ShowTrip\Data\CountedTrip;
use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\Position;
use App\Domain\Recording;
use App\Domain\Recordings;
use App\Domain\Trip;
use DateTimeImmutable;

/** The trip's days with their activities and photos. */
final readonly class PutTogether
{
    public function __construct(
        private Activities $activities,
        private Recordings $recordings,
        private Photos $photos,
    ) {
    }

    public function __invoke(CountedTrip $counted): ShownTrip
    {
        $trip = $counted->trip;
        $activities = array_values(array_filter(
            $this->activities->in($trip->period->in($trip->zone)),
            static fn (Activity $activity): bool => !$activity->isVirtual(),
        ));
        $part = array_values(array_filter(
            $activities,
            static fn (Activity $activity): bool => !$activity->id->isIn($trip->leftOut),
        ));
        $left = array_values(array_filter(
            $activities,
            static fn (Activity $activity): bool => $activity->id->isIn($trip->leftOut),
        ));
        $recordings = $this->recordings($part);
        $photos = $this->photos->of($trip->photos());
        $shown = [];
        foreach ($photos as $id => $photo) {
            $shown[$id] = new ShownPhoto($photo, $trip->caption($photo->id), self::place($photo, $recordings));
        }

        return new ShownTrip(
            $trip,
            array_map(
                static fn (Day $day): ShownDay => self::day($day, $counted, $part, $left, $recordings, $shown),
                $trip->period->days,
            ),
            self::cover($trip, $shown),
            $counted->share,
        );
    }

    /**
     * @param list<Activity> $part
     * @param list<Activity> $left
     * @param array<string, Recording> $recordings
     * @param array<string, ShownPhoto> $photos
     */
    private static function day(
        Day $day,
        CountedTrip $counted,
        array $part,
        array $left,
        array $recordings,
        array $photos,
    ): ShownDay {
        $span = $day->in($counted->trip->zone);
        $decided = $counted->trip->day($day);

        return new ShownDay(
            $day,
            $span,
            $decided->title,
            $decided->note,
            array_map(
                static fn (Activity $activity): ShownActivity => new ShownActivity(
                    $activity,
                    $recordings[$activity->id->asString()]->heights ?? [],
                ),
                // an activity is part of the day it started
                self::startedIn($part, $span->holds(...)),
            ),
            self::startedIn($left, $span->holds(...)),
            // one that no longer exists is left out
            array_values(array_filter(array_map(
                static fn (HubId $id): ?ShownPhoto => $photos[$id->asString()] ?? null,
                $decided->photos->photos ?? [],
            ))),
            $counted->photosOn($day),
            $decided->photos?->isChosen() === true,
        );
    }

    /**
     * @param list<Activity> $activities
     * @param callable(DateTimeImmutable): bool $when
     * @return list<Activity>
     */
    private static function startedIn(array $activities, callable $when): array
    {
        return array_values(array_filter(
            $activities,
            static fn (Activity $activity): bool => $when($activity->startedAt),
        ));
    }

    /**
     * The recordings of activities: those kept, and the others read now.
     *
     * @param list<Activity> $activities
     * @return array<string, Recording>
     */
    private function recordings(array $activities): array
    {
        $kept = $this->recordings->of($activities);
        $missing = array_values(array_filter(
            $activities,
            static fn (Activity $activity): bool => !isset($kept[$activity->id->asString()]),
        ));
        $read = $this->activities->recordings(array_map(
            static fn (Activity $activity): HubId => $activity->id,
            $missing,
        ));
        foreach ($missing as $activity) {
            // without one the trip is shown without its heights, and it is read the next time
            $recording = $read[$activity->id->asString()] ?? null;
            if ($recording !== null) {
                $this->recordings->keep($activity, $recording);
                $kept[$activity->id->asString()] = $recording;
            }
        }

        return $kept;
    }

    /**
     * Where a photo belongs on the map: where it was taken, or, when it does not say, where the activity was then.
     *
     * @param array<string, Recording> $recordings
     */
    private static function place(Photo $photo, array $recordings): ?Position
    {
        if ($photo->position !== null) {
            return $photo->position;
        }
        foreach ($recordings as $recording) {
            $place = $recording->at($photo->takenAt);
            if ($place !== null) {
                return $place;
            }
        }

        return null;
    }

    /** @param array<string, ShownPhoto> $photos */
    private static function cover(Trip $trip, array $photos): ?ShownPhoto
    {
        $cover = $trip->coverPhoto();

        return $cover === null ? null : $photos[$cover->asString()] ?? array_values($photos)[0] ?? null;
    }
}
