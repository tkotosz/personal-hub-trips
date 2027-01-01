<?php

declare(strict_types=1);

namespace App\Domain;

/** A lake with its laps as they were ridden. */
final readonly class DrawnLake
{
    /**
     * @param list<DrawnLap> $laps the first one first
     * @param list<DrawnLap> $leftOut those the owner said were none, the first one first
     * @param list<string> $way encoded lines: a lap once there is one, else the way suggested
     */
    private function __construct(
        public array $laps,
        public array $leftOut,
        public LapSums $sums,
        public array $way,
    ) {
    }

    /**
     * @param list<Activity> $activities a lap with a ride that is not among them is left out: it is gone, or visitors
     *     may not see it
     */
    public static function of(Lake $lake, array $activities, LapFinder $finder): self
    {
        $rides = [];
        foreach ($activities as $activity) {
            $rides[$activity->id->asString()] = $activity;
        }
        $laps = $leftOut = [];
        foreach ($lake->laps as $lap) {
            $drawn = self::lap($lake, $lap, $rides, $finder);
            if ($drawn !== null && $lap->isLap) {
                $laps[] = $drawn;
            } elseif ($drawn !== null) {
                $leftOut[] = $drawn;
            }
        }
        $laps = self::withTheFastest(self::inOrder($laps));

        return new self($laps, self::inOrder($leftOut), LapSums::of($laps), self::way($laps) ?? $lake->way);
    }

    /** @param array<string, Activity> $rides by id */
    private static function lap(Lake $lake, Lap $lap, array $rides, LapFinder $finder): ?DrawnLap
    {
        $mine = $days = [];
        foreach ($lap->activities as $id) {
            $ride = $rides[$id->asString()] ?? null;
            if ($ride === null) {
                return null;
            }
            $mine[] = $ride;
            $day = Day::of($ride->startedAt, $lake->zone);
            $days[$day->asString()] = $day;
        }

        return new DrawnLap($lap, $finder->measure($lake, $mine), array_values($days), false);
    }

    /**
     * @param list<DrawnLap> $laps
     * @return list<DrawnLap>
     */
    private static function inOrder(array $laps): array
    {
        usort($laps, static fn (DrawnLap $a, DrawnLap $b): int
            => $a->found->rides[0]->startedAt <=> $b->found->rides[0]->startedAt);

        return $laps;
    }

    /**
     * @param list<DrawnLap> $laps
     * @return list<DrawnLap> of two that took as long, the first one is the fastest
     */
    private static function withTheFastest(array $laps): array
    {
        $fastest = array_reduce($laps, static fn (?DrawnLap $fastest, DrawnLap $lap): ?DrawnLap
            => $lap->mayBeFastest()
                && ($fastest === null || $lap->found->durationSeconds < $fastest->found->durationSeconds)
                    ? $lap
                    : $fastest);

        return array_map(static fn (DrawnLap $lap): DrawnLap => $lap === $fastest ? $lap->asFastest() : $lap, $laps);
    }

    /**
     * @param list<DrawnLap> $laps
     * @return ?list<string> of the last one that may be the fastest, else of the last one
     */
    private static function way(array $laps): ?array
    {
        $comparable = array_filter($laps, static fn (DrawnLap $lap): bool => $lap->mayBeFastest());

        return (array_last($comparable) ?? array_last($laps))?->found->route;
    }
}
