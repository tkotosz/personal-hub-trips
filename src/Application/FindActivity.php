<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Activities;
use App\Domain\Activity;
use App\Domain\InvalidValue;

/** The activity an id is of. */
final readonly class FindActivity
{
    public function __construct(private Activities $activities)
    {
    }

    public function by(string $id): Activity|InvalidValue
    {
        return array_find(
            $this->activities->all(),
            static fn (Activity $activity): bool => $activity->id->asString() === $id,
        ) ?? new InvalidValue('activityId', 'NOT_FOUND', 'There is no such activity.');
    }
}
