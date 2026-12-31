<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\InvalidValue;
use App\Domain\Trail;
use App\Domain\TrailAnswer;

/** An outing of a trail, by the id of its activity. */
final readonly class FindOuting
{
    public static function of(Trail $trail, string $activityId): TrailAnswer|InvalidValue
    {
        return array_find(
            $trail->outings(),
            static fn (TrailAnswer $outing): bool => $outing->activity->asString() === $activityId,
        ) ?? new InvalidValue('activityId', 'NOT_PART', 'This activity is not part of the trail.');
    }
}
