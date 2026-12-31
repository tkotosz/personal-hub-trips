<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

use App\Domain\Activity;
use App\Domain\Passage;

/** An activity, and how much of it was on the trail. */
final readonly class OnTrail
{
    public function __construct(public Activity $activity, public Passage $passage)
    {
    }
}
