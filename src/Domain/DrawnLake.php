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
     * @param list<string> $suggested the way suggested
     */
    private function __construct(
        public array $laps,
        public array $leftOut,
        public LapSums $sums,
        public array $way,
        private array $suggested,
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

        return self::with(self::withTheFastest(self::inOrder($laps)), self::inOrder($leftOut), $lake->way);
    }

    /** For others: a lap nobody can tell the part of its ride of would show them the whole ride. */
    public function withoutLostParts(): self
    {
        $laps = array_values(array_filter(
            $this->laps,
            static fn (DrawnLap $lap): bool => !$lap->found->isLostPart,
        ));

        return self::with($laps, $this->leftOut, $this->suggested);
    }

    /**
     * @param list<DrawnLap> $laps
     * @param list<DrawnLap> $leftOut
     * @param list<string> $suggested
     */
    private static function with(array $laps, array $leftOut, array $suggested): self
    {
        return new self($laps, $leftOut, LapSums::of($laps), self::way($laps) ?? $suggested, $suggested);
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

        return new DrawnLap($lap, $finder->measure($lake, $mine, $lap->isPart), array_values($days), false);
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
