<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Day;
use App\Domain\InvalidValue;
use App\Domain\Trip;

/** A day of a trip, as it was written. */
final readonly class FindDay
{
    public static function of(Trip $trip, string $day): Day|InvalidValue
    {
        $day = Day::from($day, 'day');

        return $day instanceof InvalidValue || $trip->period->has($day)
            ? $day
            : new InvalidValue('day', 'NOT_IN_TRIP', 'The trip does not have this day.');
    }
}
