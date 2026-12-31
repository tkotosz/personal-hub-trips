<?php

declare(strict_types=1);

namespace App\Domain;

/** How a trail is done. */
enum TrailKind: string
{
    case OnFoot = 'ON_FOOT';
    case ByBike = 'BY_BIKE';

    private const array ON_FOOT = [
        'hiking', 'walking', 'casual_walking', 'speed_walking',
        'running', 'trail_running', 'street_running', 'ultra_run',
    ];

    /** Whether an activity of this sport may be on it (a Garmin type key; every ride outdoors is `cycling`). */
    public function takes(string $sport): bool
    {
        return $this === self::OnFoot ? in_array($sport, self::ON_FOOT, true) : $sport === 'cycling';
    }
}
