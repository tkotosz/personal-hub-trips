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

    /** Of a ride, two points in a row are never farther apart. */
    private const float JUMP_METERS = 1000.0;
    /** What draws a route over the sea gives it a point about every 100 meters, each at height 0. */
    private const array AT_SEA_METERS = [60.0, 101.0];
    /** A rise that is lower is none: heights go up and down a little on flat ground. */
    private const float RISE_METERS = 5.0;
    /** Farther up or down than any place on earth. */
    private const float HIGHEST_METERS = 12_000.0;
    private const float LONGEST_METERS = 1_000_000.0;
    private const int MOST_FERRIES = 50;

    /**
     * @param string $line encoded
     * @param list<int> $alongMeters how far each point is, ferries not counted
     * @param list<int> $heights
     */
    private function __construct(
        public float $meters,
        public int $climbMeters,
        public string $line,
        public array $alongMeters,
        public array $heights,
    ) {
    }

    /** @param list<array{float, float, ?float}> $points latitude and longitude in degrees, height in meters */
    public static function along(array $points): self|InvalidValue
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
        $along = [0.0];
        foreach ($isFerry as $i => $ferry) {
            $along[] = $along[$i] + ($ferry ? 0.0 : $way[$i][0]->metersTo($way[$i + 1][0]));
        }
        $meters = $along[count($along) - 1];
        if ($way === [] || $meters <= 0.0 || $meters > self::LONGEST_METERS) {
            return self::noLine('It has no track to ride or walk, or one that is too long for a day.');
        }
        $shown = self::shown($along, $isFerry);
        if ($shown === null) {
            return self::noLine('It has more gaps than a day has ferries.');
        }

        return new self(
            round($meters, 1),
            self::climb(array_column($way, 1), $isFerry),
            EncodedLine::of(array_map(static fn (int $i): array
                => [$way[$i][0]->latitude, $way[$i][0]->longitude], $shown)),
            array_map(static fn (int $i): int => (int) round($along[$i]), $shown),
            array_map(static fn (int $i): int => (int) round($way[$i][1]), $shown),
        );
    }

    /**
     * @param list<array{Position, float}> $way
     * @return list<bool> whether the way from each point to the next one is on a ferry
     */
    private static function ferries(array $way): array
    {
        $isJump = $isAtSea = [];
        for ($i = 0, $last = count($way) - 1; $i < $last; $i++) {
            $meters = $way[$i][0]->metersTo($way[$i + 1][0]);
            $isJump[] = $meters > self::JUMP_METERS;
            $isAtSea[] = $meters > self::AT_SEA_METERS[0] && $meters < self::AT_SEA_METERS[1]
                && $way[$i][1] === 0.0 && $way[$i + 1][1] === 0.0;
        }

        return array_map(
            // one such step alone can be a road along the sea
            static fn (bool $isJump, int $i): bool => $isJump
                || ($isAtSea[$i] && (($isAtSea[$i - 1] ?? false) || ($isAtSea[$i + 1] ?? false))),
            $isJump,
            array_keys($isJump),
        );
    }

    /**
     * The points that stay: both ends, those where a ferry leaves and lands, and others the same distance apart.
     *
     * @param list<float> $along
     * @param list<bool> $isFerry
     * @return ?list<int> null when there are too many ferries
     */
    private static function shown(array $along, array $isFerry): ?array
    {
        $last = count($along) - 1;
        $isEnd = static fn (int $i): bool => $i === 0 || $i === $last
            || ($isFerry[$i - 1] ?? false) !== ($isFerry[$i] ?? false);
        $ends = array_filter(array_keys($along), $isEnd);
        if (count($ends) > 2 * self::MOST_FERRIES + 2) {
            return null;
        }
        $apart = $along[$last] / (self::MOST_POINTS - count($ends) - 1);
        $shown = [];
        $next = 0.0;
        foreach ($along as $i => $meters) {
            if (isset($ends[$i]) || ($meters >= $next && !($isFerry[$i - 1] ?? false))) {
                $shown[] = $i;
                $next = $meters + $apart;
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
