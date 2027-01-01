<?php

declare(strict_types=1);

namespace App\Application\AddLap\Data;

use App\Domain\Activity;

final readonly class CheckedRides
{
    /**
     * @param non-empty-list<Activity> $rides in the order they were ridden
     * @param list<Activity> $activities every one there is
     */
    public function __construct(public string $lake, public array $rides, public array $activities)
    {
    }
}
