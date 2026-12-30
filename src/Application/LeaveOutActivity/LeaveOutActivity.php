<?php

declare(strict_types=1);

namespace App\Application\LeaveOutActivity;

use App\Application\LeaveOutActivity\Component\Decide;
use App\Application\LeaveOutActivity\Data\ActivityToLeaveOut;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: an activity of the trip's days is not part of the trip, or is again. */
final readonly class LeaveOutActivity
{
    /** @return Pipeline<ActivityToLeaveOut, Trip, InvalidValue|NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(ActivityToLeaveOut::class, 'Leave out activity')
            ->pipe(Decide::class);
    }
}
