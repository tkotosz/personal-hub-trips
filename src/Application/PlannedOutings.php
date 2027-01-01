<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Activity;
use App\Domain\Corridor;
use App\Domain\NoSuchTrail;
use App\Domain\Plan\PlannedTrip;
use App\Domain\Trail;
use App\Domain\TrailAnswer;

/**
 * What the owner planned to do of a trail is part of it once it is done, without being asked about. They can take it
 * off again as any other outing: an activity they answered is never touched.
 */
final readonly class PlannedOutings
{
    public function __construct(private FindTrail $find)
    {
    }

    /**
     * The trail with the activities of these days that went along it.
     *
     * @param list<PlannedTrip> $planned the outings that are planned on it
     * @param list<Activity> $activities
     */
    public function take(Trail $trail, array $planned, Corridor $corridor, array $activities): Trail|NoSuchTrail
    {
        $done = array_values(array_filter($activities, static fn (Activity $activity): bool
            => $trail->answer($activity->id) === null
                && $trail->kind->takes($activity->sport)
                && self::of($planned, $activity) !== null
                && $corridor->passageOf($activity)->touches()));

        return $done === [] ? $trail : $this->find->change($trail->id->asString(), static fn (Trail $trail): Trail
            => array_reduce($done, static fn (Trail $trail, Activity $activity): Trail
                => $trail->answer($activity->id) === null
                    ? $trail->answered(TrailAnswer::of($activity->id, true))
                    : $trail, $trail));
    }

    /**
     * The planned one an activity was done on.
     *
     * @param list<PlannedTrip> $planned
     */
    public static function of(array $planned, Activity $activity): ?PlannedTrip
    {
        return array_find($planned, static fn (PlannedTrip $trip): bool => $trip->has($activity->startedAt));
    }
}
