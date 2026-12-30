<?php

declare(strict_types=1);

namespace App\Application\LeaveOutActivity\Component;

use App\Application\FindTrip;
use App\Application\LeaveOutActivity\Data\ActivityToLeaveOut;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;

final readonly class Decide
{
    public function __construct(private FindTrip $find)
    {
    }

    public function __invoke(ActivityToLeaveOut $command): Trip|InvalidValue|NoSuchTrip
    {
        $activity = HubId::from($command->activityId, 'activityId');
        if ($activity instanceof InvalidValue) {
            return $activity;
        }

        return $this->find->change($command->trip, static fn (Trip $trip): Trip
            => $command->leftOut ? $trip->without($activity) : $trip->withAgain($activity));
    }
}
