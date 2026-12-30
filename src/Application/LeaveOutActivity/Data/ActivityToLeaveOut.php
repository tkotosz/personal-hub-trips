<?php

declare(strict_types=1);

namespace App\Application\LeaveOutActivity\Data;

final readonly class ActivityToLeaveOut
{
    /** @param bool $leftOut false: it is part of the trip again */
    public function __construct(public string $trip, public string $activityId, public bool $leftOut)
    {
    }
}
