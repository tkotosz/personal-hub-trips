<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/**
 * A way with the distance of each of its points from the start, and where on it places are. The same rules as
 * `placesAlong` in github.com/tkotosz/gpx: both are tested with the same example.
 *
 * @phpstan-type Pass array{along: float, away: float}
 */
final readonly class MeasuredWay
{
    /** What the distances in GPX files are measured with. */
    private const float EARTH_METERS = 6_371_008.8;
    /** To come this much farther off than the nearest time still counts as passing a place. */
    private const float SAME_PASS_METERS = 15.0;

    /**
     * @param list<array{float, float}> $points latitude and longitude
     * @param list<float> $along
     * @param array<int, true> $starts the points that begin another piece: the step to them is no way
     */
    public function __construct(public array $points, public array $along, public array $starts = [])
    {
    }

    /** @param list<list<array{float, float}>> $pieces */
    public static function of(array $pieces): self
    {
        $points = $along = $starts = [];
        foreach ($pieces as $piece) {
            $starts[count($points)] = true;
            foreach ($piece as $i => $point) {
                $last = count($points) - 1;
                $along[] = $last < 0 ? 0.0 : $along[$last] + ($i === 0 ? 0.0 : self::meters($points[$last], $point));
                $points[] = $point;
            }
        }

        return new self($points, $along, $starts);
    }

    /**
     * @param array{float, float} $a
     * @param array{float, float} $b
     */
    public static function meters(array $a, array $b): float
    {
        $part = sin(deg2rad($b[0] - $a[0]) / 2) ** 2
            + cos(deg2rad($a[0])) * cos(deg2rad($b[0])) * sin(deg2rad($b[1] - $a[1]) / 2) ** 2;

        return 2 * self::EARTH_METERS * asin(min(1.0, sqrt($part)));
    }

    public function length(): float
    {
        return $this->along[count($this->along) - 1] ?? 0.0;
    }

    /** The index of the last point at or before a distance. */
    public function pointBefore(float $along): int
    {
        $low = 0;
        $high = count($this->points) - 1;
        while ($low < $high) {
            $middle = intdiv($low + $high + 1, 2);
            if ($this->along[$middle] <= $along) {
                $low = $middle;
            } else {
                $high = $middle - 1;
            }
        }

        return $low;
    }

    /** @return array{float, float} */
    public function positionAt(float $along): array
    {
        $i = min($this->pointBefore($along), count($this->points) - 2);
        [$a, $b] = [$this->points[$i], $this->points[$i + 1]];
        $step = $this->along[$i + 1] - $this->along[$i];
        $part = $step > 0 ? min(1.0, max(0.0, ($along - $this->along[$i]) / $step)) : 0.0;

        return [$a[0] + ($b[0] - $a[0]) * $part, $a[1] + ($b[1] - $a[1]) * $part];
    }

    /**
     * Every time the way passes a position: more than once on a stretch there and back.
     *
     * @param array{float, float} $position
     * @return list<Pass>
     */
    public function passes(array $position): array
    {
        $steps = $this->steps($position);
        $reach = $steps === [] ? 0.0 : min(array_column($steps, 'away')) + self::SAME_PASS_METERS;
        $passes = [];
        $before = null;
        foreach ($steps as $i => $pass) {
            if ($pass['away'] > $reach) {
                continue;
            }
            $last = count($passes) - 1;
            if ($before !== $i - 1 || $last < 0) {
                $passes[] = $pass;
            } elseif ($pass['away'] < $passes[$last]['away']) {
                $passes[$last] = $pass;
            }
            $before = $i;
        }

        return $passes;
    }

    /**
     * Where on the way each of a list of positions is. When the way passes one several times, the order of the list
     * decides: the passes are chosen so that the list runs backwards as rarely as possible. Where that makes no
     * difference the nearer pass is meant, and the earlier one of those equally near.
     *
     * @param list<array{float, float}> $positions
     * @return list<Pass>
     */
    public function places(array $positions): array
    {
        // for each position, each of its passes: how often the list runs backwards up to there, how much farther off
        // than the nearest ones all of them are, and which one of the position before that takes
        $choices = [];
        foreach ($positions as $position) {
            $last = $choices[count($choices) - 1] ?? [];
            $now = [];
            $passes = $this->passes($position);
            $nearest = $passes === [] ? 0.0 : min(array_column($passes, 'away'));
            foreach ($passes as $pass) {
                // whole meters: on one and the same road, there and back are equally near
                $farther = (int) floor($pass['away'] - $nearest);
                $best = ['pass' => $pass, 'cost' => [0, $farther], 'before' => null];
                foreach ($last as $i => $before) {
                    $cost = [
                        $before['cost'][0] + ($before['pass']['along'] > $pass['along'] ? 1 : 0),
                        $before['cost'][1] + $farther,
                    ];
                    if ($best['before'] === null || $cost < $best['cost']) {
                        $best = ['pass' => $pass, 'cost' => $cost, 'before' => $i];
                    }
                }
                $now[] = $best;
            }
            $choices[] = $now;
        }

        $places = [];
        $chosen = null;
        foreach (array_reverse($choices) as $of) {
            if ($chosen === null) {
                $costs = array_column($of, 'cost');
                $chosen = $costs === [] ? null : array_search(min($costs), $costs, true);
            }
            if (!is_int($chosen) || !isset($of[$chosen])) {
                // a way without a step: there is nowhere to be on
                return [];
            }
            $places[] = $of[$chosen]['pass'];
            $chosen = $of[$chosen]['before'];
        }

        return array_reverse($places);
    }

    /**
     * The nearest point of each step.
     *
     * @param array{float, float} $position
     * @return array<int, Pass> by the point the step leads to
     */
    private function steps(array $position): array
    {
        [$latitude, $longitude] = $position;
        $scale = cos(deg2rad($latitude));
        $meters = self::EARTH_METERS * M_PI / 180;
        $steps = [];
        for ($i = 1, $count = count($this->points); $i < $count; $i++) {
            if (isset($this->starts[$i])) {
                continue;
            }
            [$a, $b] = [$this->points[$i - 1], $this->points[$i]];
            $ax = ($a[1] - $longitude) * $scale;
            $ay = $a[0] - $latitude;
            $dx = ($b[1] - $a[1]) * $scale;
            $dy = $b[0] - $a[0];
            $length = $dx * $dx + $dy * $dy;
            $part = $length > 0 ? min(1.0, max(0.0, -($ax * $dx + $ay * $dy) / $length)) : 0.0;
            $steps[$i] = [
                'along' => $this->along[$i - 1] + ($this->along[$i] - $this->along[$i - 1]) * $part,
                'away' => hypot($ax + $dx * $part, $ay + $dy * $part) * $meters,
            ];
        }

        return $steps;
    }
}
