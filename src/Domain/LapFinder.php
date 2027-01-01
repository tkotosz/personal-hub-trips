<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use WeakMap;

/**
 * The laps around a lake among the owner's rides. A lap is a whole ride, a part of a longer one, or rides on days in a
 * row. Lengths and distances are compared as shares of the lake's loop.
 */
final readonly class LapFinder
{
    /** How long a lap is at least, a whole ride at most, and any other lap at most. */
    private const float LEAST = 0.8;
    private const float MOST_OF_A_RIDE = 1.25;
    private const float MOST = 1.4;
    /** How close a part of a ride comes back to where it began. */
    private const float CLOSED = 0.05;
    /** A longer ride is looked at in this many steps a loop, from this many places of it, and for this many parts. */
    private const int STEPS = 150;
    private const int STARTS = 400;
    private const int TRIES = 60;
    /** How long each ride of a lap of several days is at least. */
    private const float LEAST_OF_A_DAY = 0.05;
    /** How far from the end of a ride the next one may begin, and in meters, where the loop is short. */
    private const float APART = 0.05;
    private const float APART_METERS = 2000.0;
    /** How much closer another ride has to bring the ends to be a part of the lap. */
    private const float CLOSER = 0.01;
    /** @var WeakMap<Activity, LineBox> where each ride went: read once, however many lakes it is compared with */
    private WeakMap $boxes;

    public function __construct()
    {
        $this->boxes = new WeakMap();
    }

    /**
     * @param list<Activity> $rides those that are in no lap of the lake, the first one first
     * @return list<FoundLap> the first one first
     */
    public function find(Lake $lake, array $rides, DateTimeImmutable $now): array
    {
        $shore = Shore::of($lake);
        $found = $left = [];
        foreach ($rides as $ride) {
            if (!TrailKind::ByBike->takes($ride->sport) || !$this->mayComeNear($shore, $ride)) {
                continue;
            }
            $way = $shore->way($ride);
            $near = $shore->cut($way);
            if ($near === null) {
                continue;
            }
            $lap = self::inOneRide($lake, $shore, $ride, $near);
            if ($lap !== null) {
                $found[] = $lap;
            } elseif ($ride->distanceMeters >= self::LEAST_OF_A_DAY * $lake->loopMeters) {
                $left[] = [
                    $ride,
                    Day::of($ride->startedAt, $lake->zone),
                    $way->points[0],
                    $way->points[count($way->points) - 1],
                ];
            }
        }
        $found = [...$found, ...self::overDays($lake, $shore, $left, Day::of($now, $lake->zone))];
        usort($found, static fn (FoundLap $a, FoundLap $b): int
            => $a->rides[0]->startedAt <=> $b->rides[0]->startedAt);

        return $found;
    }

    /**
     * A lap that is known already.
     *
     * @param list<Activity> $rides its own, at least one, the first one first
     * @param bool $isPart whether it is known to be a part of its ride: it is never taken for the whole of it then
     */
    public function measure(Lake $lake, array $rides, bool $isPart): FoundLap
    {
        if (count($rides) > 1) {
            return self::whole($rides);
        }
        $shore = Shore::of($lake);
        $near = $this->mayComeNear($shore, $rides[0]) ? $shore->cut($shore->way($rides[0])) : null;
        $found = $near === null ? null : self::inOneRide($lake, $shore, $rides[0], $near);
        if ($isPart && $found?->isPart !== true) {
            return self::lostPart($rides[0]);
        }

        return $found ?? self::whole($rides);
    }

    /** Most rides are far from most lakes: that is seen without their points. */
    private function mayComeNear(Shore $shore, Activity $ride): bool
    {
        return $shore->mayBeNear($this->boxes[$ride] ??= LineBox::around($ride->route));
    }

    /** @param FlatWay $near its way near the lake */
    private static function inOneRide(Lake $lake, Shore $shore, Activity $ride, FlatWay $near): ?FoundLap
    {
        if ($ride->distanceMeters < self::LEAST * $lake->loopMeters) {
            return null;
        }
        if ($ride->distanceMeters <= self::MOST_OF_A_RIDE * $lake->loopMeters && $shore->gap($near) !== null) {
            return self::whole([$ride]);
        }
        $stretch = $near->meters() < self::LEAST * $lake->loopMeters
            ? null
            : self::stretch($lake->loopMeters, $shore, $near->inSteps($lake->loopMeters / self::STEPS));

        return $stretch === null ? null : self::part($ride, $stretch);
    }

    /** The part of a way that goes around the lake. Of several, one of those that come back closest to their start. */
    private static function stretch(int $loop, Shore $shore, FlatWay $way): ?FlatWay
    {
        $candidates = self::closedOnes($loop, $way);
        $every = max(1, intdiv(count($candidates), self::TRIES));
        for ($i = 0; $i < count($candidates); $i += $every) {
            $part = $way->part($candidates[$i][2], $candidates[$i][3]);
            if ($shore->gap($part) !== null) {
                return $part;
            }
        }

        return null;
    }

    /**
     * The parts of a way that are as long as a lap and come back to where they began: from places all along it, the one
     * that comes back closest from each.
     *
     * @return list<array{float, float, int, int}> how far apart the ends are, as a share of the loop rounded to 0.01,
     *     the meters, and the first and the last point; the closest ones first, then the shortest
     */
    private static function closedOnes(int $loop, FlatWay $way): array
    {
        $points = $way->points;
        $count = count($points);
        $along = [];
        $meters = 0.0;
        foreach ($way->steps() as $step) {
            $along[] = $meters += $step;
        }
        $candidates = [];
        $from = $to = 0;
        for ($start = 0; $start < $count; $start += max(1, intdiv($count, self::STARTS))) {
            while ($from < $count && $along[$from] < $along[$start] + self::LEAST * $loop) {
                $from++;
            }
            while ($to < $count && $along[$to] <= $along[$start] + self::MOST * $loop) {
                $to++;
            }
            $end = null;
            $least = INF;
            [$north, $east] = $points[$start];
            for ($i = $from; $i < $to; $i++) {
                $squared = ($points[$i][0] - $north) ** 2 + ($points[$i][1] - $east) ** 2;
                if ($squared < $least) {
                    $least = $squared;
                    $end = $i;
                }
            }
            $apart = sqrt($least) / $loop;
            if ($end !== null && $apart <= self::CLOSED) {
                $candidates[] = [round($apart, 2), $along[$end] - $along[$start], $start, $end];
            }
        }
        sort($candidates);

        return $candidates;
    }

    /**
     * Laps of rides on days in a row. One is found only once the day after its last ride is over: until then another
     * ride can be a part of it.
     *
     * @param list<array{Activity, Day, array{float, float, ?int}, array{float, float, ?int}}> $left the rides that are
     *     no lap on their own, each with its day and its first and last point
     * @return list<FoundLap>
     */
    private static function overDays(Lake $lake, Shore $shore, array $left, Day $today): array
    {
        $found = [];
        for ($first = 0; $first < count($left); $first++) {
            $last = self::endOfRun($lake->loopMeters, $shore, $left, $first);
            if ($last === null) {
                continue;
            }
            if ($left[$last][1]->next()->isBefore($today)) {
                $found[] = self::whole(array_column(array_slice($left, $first, $last - $first + 1), 0));
            }
            $first = $last;
        }

        return $found;
    }

    /**
     * The last ride of the shortest run that goes around, and of one more ride as long as that brings its ends closer.
     *
     * @param list<array{Activity, Day, array{float, float, ?int}, array{float, float, ?int}}> $left
     */
    private static function endOfRun(int $loop, Shore $shore, array $left, int $first): ?int
    {
        $end = $gap = null;
        $rides = [$left[$first][0]];
        $meters = $rides[0]->distanceMeters;
        for ($i = $first + 1; $i < count($left); $i++) {
            [$ride, $day, $start] = $left[$i];
            [, $dayBefore, , $before] = $left[$i - 1];
            $meters += $ride->distanceMeters;
            if (
                $meters > self::MOST * $loop
                || $dayBefore->next()->isBefore($day)
                || hypot($start[0] - $before[0], $start[1] - $before[1]) > max(self::APART_METERS, self::APART * $loop)
            ) {
                break;
            }
            $rides[] = $ride;
            $near = $meters < self::LEAST * $loop ? null : $shore->cut($shore->way(...$rides));
            $now = $near === null ? null : $shore->gap($near);
            if ($gap !== null && ($now === null || $now >= $gap - self::CLOSER)) {
                break;
            }
            if ($now !== null) {
                $end = $i;
                $gap = $now;
            }
        }

        return $end;
    }

    /** @param list<Activity> $rides */
    private static function whole(array $rides): FoundLap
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

    /** With another outline or length of the lake, or another route of the ride, the part is not found. */
    private static function lostPart(Activity $ride): FoundLap
    {
        return new FoundLap(
            [$ride],
            true,
            $ride->distanceMeters,
            $ride->durationSeconds,
            $ride->elevationGainMeters,
            $ride->route,
            isLostPart: true,
        );
    }

    /** How long it took and what was climbed are not known of a part: it has its share of those of the ride. */
    private static function part(Activity $ride, FlatWay $stretch): FoundLap
    {
        $meters = $stretch->meters();
        $share = min(1.0, $meters / $ride->distanceMeters);

        return new FoundLap(
            [$ride],
            true,
            $meters,
            (int) round($ride->durationSeconds * $share),
            $ride->elevationGainMeters === null ? null : $ride->elevationGainMeters * $share,
            $stretch->lines(),
        );
    }
}
