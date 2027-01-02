<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\EncodedLine;
use App\Domain\InvalidValue;
use App\Domain\Position;

/** The way of a day as its file has it, with no more points than a page needs. A ferry is no riding. */
final readonly class DrawnWay
{
    public const int MOST_POINTS = 600;

    /** A ferry is longer than that. */
    private const float FERRY_METERS = 1000.0;
    /** Without points on its way, it is a step that is so many times as long as most of the others, or this long. */
    private const float TIMES_AS_LONG = 5.0;
    private const float LONGEST_STEP_METERS = 10_000.0;
    /**
     * What draws a route over the sea gives it a point about every 100 meters, each at height 0. So has a road on flat
     * land, but there the points are no closer elsewhere.
     */
    private const array AT_SEA_METERS = [60.0, 101.0];
    private const float TIMES_AS_LONG_AT_SEA = 1.5;
    /** A rise that is lower is none: heights go up and down a little on flat ground. */
    private const float RISE_METERS = 5.0;
    /** Farther up or down than any place on earth. */
    private const float HIGHEST_METERS = 12_000.0;
    private const float LONGEST_METERS = 1_000_000.0;
    private const int MOST_FERRIES = 50;
    /** A ferry goes around land, too: it is drawn with a point about every kilometer, and all of them with so many. */
    private const float FERRY_POINT_METERS = 1000.0;
    private const int MOST_FERRY_POINTS = 50;

    /**
     * @param string $line encoded
     * @param list<int> $alongMeters how far each point is, ferries not counted
     * @param list<int> $heights
     * @param ?PlacesOnWay $places null when the file does not say where its places are
     * @param MeasuredWay $way with all of its points
     */
    private function __construct(
        public float $meters,
        public int $climbMeters,
        public string $line,
        public array $alongMeters,
        public array $heights,
        public ?PlacesOnWay $places,
        public MeasuredWay $way,
    ) {
    }

    /**
     * @param list<array{float, float, ?float}> $points latitude and longitude in degrees, height in meters
     * @param ?list<GpxPlace> $places in the order of the file; null when it does not say where they are
     */
    public static function along(array $points, ?array $places = null): self|InvalidValue
    {
        $way = [];
        foreach ($points as [$latitude, $longitude, $height]) {
            $place = Position::from($latitude, $longitude);
            if ($place instanceof InvalidValue) {
                return self::noLine('A point of it is not on earth.');
            }
            if ($height === null || abs($height) > self::HIGHEST_METERS) {
                return new InvalidValue('fileId', 'NO_HEIGHTS', 'It has points without a height that can be.');
            }
            $way[] = [$place, $height];
        }

        $isFerry = self::ferries($way);
        $along = $sailed = [0.0];
        foreach ($isFerry as $i => $ferry) {
            $step = $way[$i][0]->metersTo($way[$i + 1][0]);
            $along[] = $along[$i] + ($ferry ? 0.0 : $step);
            $sailed[] = $sailed[$i] + ($ferry ? $step : 0.0);
        }
        $meters = $along[count($along) - 1];
        if ($way === [] || $meters <= 0.0 || $meters > self::LONGEST_METERS) {
            return self::noLine('It has no track to ride or walk, or one that is too long for a day.');
        }
        $shown = self::shown($along, $sailed, $isFerry);
        if ($shown === null) {
            return self::noLine('It has more gaps than a day has ferries.');
        }

        $measured = new MeasuredWay(
            array_map(static fn (array $point): array => [$point[0]->latitude, $point[0]->longitude], $way),
            $along,
        );
        $onWay = $places === null ? null : PlacesOnWay::of($places, $measured);
        if ($onWay instanceof InvalidValue) {
            return $onWay;
        }

        return new self(
            round($meters, 1),
            self::climb(array_column($way, 1), $isFerry),
            EncodedLine::of(array_map(static fn (int $i): array
                => [$way[$i][0]->latitude, $way[$i][0]->longitude], $shown)),
            array_map(static fn (int $i): int => (int) round($along[$i]), $shown),
            array_map(static fn (int $i): int => (int) round($way[$i][1]), $shown),
            $onWay,
            $measured,
        );
    }

    /**
     * @param list<array{Position, float}> $way
     * @return list<bool> whether the way from each point to the next one is on a ferry
     */
    private static function ferries(array $way): array
    {
        $steps = $onLand = [];
        for ($i = 0, $last = count($way) - 1; $i < $last; $i++) {
            $steps[$i] = $way[$i][0]->metersTo($way[$i + 1][0]);
            $isAtSea = $steps[$i] > self::AT_SEA_METERS[0] && $steps[$i] < self::AT_SEA_METERS[1]
                && $way[$i][1] === 0.0 && $way[$i + 1][1] === 0.0;
            if (!$isAtSea) {
                $onLand[$i] = $steps[$i];
            }
        }
        $sorted = $onLand;
        sort($sorted);
        // the one in the middle; without any, nothing says what is a ferry
        $usual = $sorted[intdiv(count($sorted), 2)] ?? INF;
        $jump = max(self::FERRY_METERS, min(self::TIMES_AS_LONG * $usual, self::LONGEST_STEP_METERS));

        $isFerry = [];
        [$from, $atSea] = [0, 0.0];
        foreach ($steps as $i => $meters) {
            $isFerry[$i] = $meters > $jump;
            if (isset($onLand[$i]) || $meters < self::TIMES_AS_LONG_AT_SEA * $usual) {
                [$from, $atSea] = [$i + 1, 0.0];
                continue;
            }
            $atSea += $meters;
            for (; $atSea > self::FERRY_METERS && $from <= $i; $from++) {
                $isFerry[$from] = true;
            }
        }

        return array_values($isFerry);
    }

    /**
     * The points that stay: both ends, those where a ferry leaves and lands, and others the same distance apart.
     *
     * @param list<float> $along
     * @param list<float> $sailed how far it is by ferry up to each point
     * @param list<bool> $isFerry
     * @return ?list<int> null when there are too many ferries
     */
    private static function shown(array $along, array $sailed, array $isFerry): ?array
    {
        $last = count($along) - 1;
        $isEnd = static fn (int $i): bool => $i === 0 || $i === $last
            || ($isFerry[$i - 1] ?? false) !== ($isFerry[$i] ?? false);
        $ends = array_filter(array_keys($along), $isEnd);
        if (count($ends) > 2 * self::MOST_FERRIES + 2) {
            return null;
        }
        $atSea = max(self::FERRY_POINT_METERS, $sailed[$last] / self::MOST_FERRY_POINTS);
        $apart = $along[$last] / (self::MOST_POINTS - count($ends) - (int) ($sailed[$last] / $atSea) - 1);
        $shown = [];
        // one in each stretch of that length: after a long step the next one comes the sooner
        $stretch = [-1, 0];
        foreach ($along as $i => $meters) {
            $now = [(int) floor($meters / $apart), (int) floor($sailed[$i] / $atSea)];
            if (isset($ends[$i]) || $now[0] > $stretch[0] || $now[1] > $stretch[1]) {
                $shown[] = $i;
                $stretch = $now;
            }
        }

        return $shown;
    }

    /**
     * @param list<float> $heights
     * @param list<bool> $isFerry
     */
    private static function climb(array $heights, array $isFerry): int
    {
        $climb = 0.0;
        $low = $heights[0] ?? 0.0;
        foreach ($heights as $i => $height) {
            if ($isFerry[$i - 1] ?? false) {
                $low = $height;
            } elseif ($height > $low + self::RISE_METERS) {
                $climb += $height - $low;
                $low = $height;
            }
            $low = min($low, $height);
        }

        return (int) round($climb);
    }

    private static function noLine(string $message): InvalidValue
    {
        return new InvalidValue('fileId', 'NO_LINE', $message);
    }
}
