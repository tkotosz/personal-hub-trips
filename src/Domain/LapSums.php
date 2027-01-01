<?php

declare(strict_types=1);

namespace App\Domain;

/** The laps around a lake, or some of them, in numbers. */
final readonly class LapSums
{
    /**
     * @param int $count 0: still to ride
     * @param ?int $fastestSeconds null when none may be the fastest
     * @param ?float $elevationGainMeters of the fastest one, else of the last one
     * @param ?Day $firstFrom the first day of the first one
     * @param ?Day $firstTo its last day
     * @param ?Day $lastTo the last day of the last one
     * @param ?float $rideMeters how long the last ride was, when every lap was a part of a longer one
     */
    private function __construct(
        public int $count,
        public float $distanceMeters,
        public int $durationSeconds,
        public ?int $fastestSeconds,
        public ?float $elevationGainMeters,
        public ?Day $firstFrom,
        public ?Day $firstTo,
        public ?Day $lastTo,
        public ?float $rideMeters,
    ) {
    }

    /** @param list<DrawnLap> $laps the first one first */
    public static function of(array $laps): self
    {
        $first = $laps[0] ?? null;
        $last = array_last($laps);
        $fastest = array_find($laps, static fn (DrawnLap $lap): bool => $lap->isFastest);

        return new self(
            count($laps),
            array_sum(array_map(static fn (DrawnLap $lap): float => $lap->found->distanceMeters, $laps)),
            array_sum(array_map(static fn (DrawnLap $lap): int => $lap->found->durationSeconds, $laps)),
            $fastest?->found->durationSeconds,
            ($fastest ?? $last)?->found->elevationGainMeters,
            $first?->from(),
            $first?->to(),
            $last?->to(),
            array_all($laps, static fn (DrawnLap $lap): bool => $lap->found->isPart)
                ? $last?->found->rideMeters()
                : null,
        );
    }
}
