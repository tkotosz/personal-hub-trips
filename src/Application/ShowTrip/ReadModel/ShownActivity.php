<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\Activity;

final readonly class ShownActivity
{
    /** @param list<int> $heights along its way, in meters */
    public function __construct(public Activity $activity, public array $heights)
    {
    }
}
