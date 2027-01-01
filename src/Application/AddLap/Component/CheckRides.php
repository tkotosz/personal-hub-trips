<?php

declare(strict_types=1);

namespace App\Application\AddLap\Component;

use App\Application\AddLap\Data\CheckedRides;
use App\Application\AddLap\Data\LapToAdd;
use App\Application\FindLake;
use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchLake;

/** Each is there and says where it went. */
final readonly class CheckRides
{
    public function __construct(private FindLake $find, private Activities $activities)
    {
    }

    public function __invoke(LapToAdd $command): CheckedRides|InvalidValue|NoSuchLake
    {
        $lake = $this->find->by($command->lake);
        if ($lake instanceof NoSuchLake) {
            return $lake;
        }
        // all of them, the first one first: so these are in the order they were ridden
        $rides = array_values(array_filter(
            $this->activities->all(),
            static fn (Activity $activity): bool => in_array($activity->id->asString(), $command->activityIds, true),
        ));
        if ($rides === [] || count($rides) < count(array_unique($command->activityIds))) {
            return new InvalidValue('activityIds', 'NOT_FOUND', 'A lap has at least one ride, and the hub has each.');
        }

        return array_any($rides, static fn (Activity $ride): bool => $ride->route === [])
            ? new InvalidValue('activityIds', 'NO_ROUTE', 'The hub does not know where one of them went.')
            : new CheckedRides($command->lake, array_map(static fn (Activity $ride): HubId => $ride->id, $rides));
    }
}
