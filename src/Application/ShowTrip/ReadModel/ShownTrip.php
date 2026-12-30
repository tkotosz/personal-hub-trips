<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\Trip;

/** A trip, as its page shows it. */
final readonly class ShownTrip
{
    /** @param list<ShownDay> $days */
    public function __construct(public Trip $trip, public array $days, public ?ShownPhoto $cover)
    {
    }

    public function distanceMeters(): float
    {
        return array_sum(array_map(static fn (ShownDay $day): float => $day->distanceMeters(), $this->days));
    }

    public function durationSeconds(): int
    {
        return array_sum(array_map(static fn (ShownDay $day): int => $day->durationSeconds(), $this->days));
    }

    public function elevationGainMeters(): float
    {
        return array_sum(array_map(static fn (ShownDay $day): float => $day->elevationGainMeters(), $this->days));
    }

    /** Those the owner was never in before the trip. */
    public function newTowns(): int
    {
        return array_sum(array_map(static fn (ShownDay $day): int => count(array_filter(
            $day->towns(),
            static fn (TownReached $town): bool => $town->isFirst,
        )), $this->days));
    }

    /** Those the owner had not reached before the trip. */
    public function newSummits(): int
    {
        return array_sum(array_map(static fn (ShownDay $day): int => count(array_filter(
            $day->summits(),
            static fn (SummitReached $summit): bool => $summit->isFirst,
        )), $this->days));
    }
}
