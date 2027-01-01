<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** The laps around a lake among the owner's rides. It finds none yet, and takes a lap for its whole rides. */
final readonly class LapFinder
{
    /**
     * @param list<Activity> $rides those that are in no lap of the lake, the first one first
     * @return list<FoundLap> the first one first
     */
    public function find(Lake $lake, array $rides, DateTimeImmutable $now): array
    {
        return [];
    }

    /**
     * A lap that is known already.
     *
     * @param list<Activity> $rides its own, at least one, the first one first
     */
    public function measure(Lake $lake, array $rides): FoundLap
    {
        $climbs = array_map(static fn (Activity $ride): ?float => $ride->elevationGainMeters, $rides);

        return new FoundLap(
            $rides,
            false,
            array_sum(array_map(static fn (Activity $ride): float => $ride->distanceMeters, $rides)),
            array_sum(array_map(static fn (Activity $ride): int => $ride->durationSeconds, $rides)),
            in_array(null, $climbs, true) ? null : array_sum($climbs),
            array_merge(...array_map(static fn (Activity $ride): array => $ride->route, $rides)),
        );
    }
}
