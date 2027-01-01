<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\ReadRecordings;
use App\Application\ShowTrip\Data\AskedTrip;
use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\HubId;
use App\Domain\Recording;
use App\Domain\Trip;
use DateTimeImmutable;

/** The trip's days with their activities and photos. */
final readonly class PutTogether
{
    public function __construct(private ReadRecordings $recordings)
    {
    }

    public function __invoke(AskedTrip $asked): ShownTrip
    {
        $trip = $asked->trip;
        $activities = array_values(array_filter(
            $asked->activities,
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
        $recordings = $this->recordings->of($part);
        $part = array_map(static fn (Activity $activity): Activity
            => $activity->endingWith($recordings[$activity->id->asString()] ?? null), $part);
        $shown = [];
        foreach ($asked->photos->answer() as $id => $photo) {
            $shown[$id] = new ShownPhoto(
                $photo,
                $trip->caption($photo->id),
                $photo->place($recordings),
                $photo->placedBy($recordings),
                $trip->isOneDay() ? $photo->onWay($recordings) : null,
            );
        }

        return new ShownTrip(
            $trip,
            array_map(
                static fn (Day $day): ShownDay => self::day($day, $asked, $part, $left, $recordings, $shown),
                $trip->period->days,
            ),
            self::cover($trip, $shown),
            $asked->share,
            $asked->site,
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
        AskedTrip $asked,
        array $part,
        array $left,
        array $recordings,
        array $photos,
    ): ShownDay {
        $span = $day->in($asked->trip->zone);
        $decided = $asked->trip->day($day);
        $heights = static fn (Activity $activity): array => $recordings[$activity->id->asString()]->heights ?? [];

        return new ShownDay(
            $day,
            $span,
            $decided->title,
            $decided->note,
            array_map(
                static fn (Activity $activity): ShownActivity => new ShownActivity(
                    $activity,
                    $asked->trip->isOneDay() ? $heights($activity) : Recording::hundredOf($heights($activity)),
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
            $asked->photosOn($day),
            $decided->photos?->isChosen() === true,
            $decided->mainPhoto,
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

    /** @param array<string, ShownPhoto> $photos */
    private static function cover(Trip $trip, array $photos): ?ShownPhoto
    {
        $cover = $trip->coverPhoto();

        return $cover === null ? null : $photos[$cover->asString()] ?? array_values($photos)[0] ?? null;
    }
}
