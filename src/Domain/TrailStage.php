<?php

declare(strict_types=1);

namespace App\Domain;

/** A stage of a trail: its line as points the same distance apart, about 100 meters, both of its ends among them. */
final readonly class TrailStage
{
    private const float METERS_APART = 100.0;
    private const float LONGEST_METERS = 10_000_000.0;

    /**
     * @param int $number as those who made the trail count it
     * @param float $meters measured on the line it was made from, not from point to point
     * @param non-empty-list<array{float, float, int}> $points latitude, longitude, and height in meters
     */
    public function __construct(public int $number, public Name $name, public float $meters, public array $points)
    {
    }

    /** @param list<array{float, float, float}> $line latitude, longitude, and height in meters */
    public static function along(int $number, Name $name, array $line): self|InvalidValue
    {
        $lengths = [0.0];
        for ($i = 1, $count = count($line); $i < $count; $i++) {
            $lengths[] = $lengths[$i - 1] + self::meters($line[$i - 1], $line[$i]);
        }
        $meters = $lengths[count($lengths) - 1];
        if ($line === [] || $meters <= 0.0) {
            return new InvalidValue('fileId', 'NO_LINE', "Stage $number has no line.");
        }
        if ($meters > self::LONGEST_METERS) {
            return new InvalidValue('fileId', 'NO_LINE', "Stage $number is longer than any trail.");
        }

        $parts = max(1, (int) round($meters / self::METERS_APART));
        $points = [];
        $next = 1;
        do {
            $here = $meters * count($points) / $parts;
            while ($next < count($line) - 1 && $lengths[$next] < $here) {
                $next++;
            }
            [$start, $end] = [$line[$next - 1], $line[$next]];
            $length = $lengths[$next] - $lengths[$next - 1];
            $share = $length > 0.0 ? min(1.0, ($here - $lengths[$next - 1]) / $length) : 1.0;
            $points[] = [
                round($start[0] + $share * ($end[0] - $start[0]), 5),
                round($start[1] + $share * ($end[1] - $start[1]), 5),
                (int) round($start[2] + $share * ($end[2] - $start[2])),
            ];
        } while (count($points) <= $parts);

        return new self($number, $name, $meters, $points);
    }

    /** From point to point: a rise of a few meters in between is not in it. */
    public function climbMeters(): int
    {
        $climb = 0;
        foreach ($this->points as $i => $point) {
            $climb += max(0, $point[2] - ($this->points[$i - 1] ?? $point)[2]);
        }

        return $climb;
    }

    /** What each of its points stands for. */
    public function metersPerPoint(): float
    {
        return $this->meters / count($this->points);
    }

    /**
     * @param array{float, float, float} $a
     * @param array{float, float, float} $b
     */
    private static function meters(array $a, array $b): float
    {
        return Position::fromTrusted($a[0], $a[1])->metersTo(Position::fromTrusted($b[0], $b[1]));
    }
}
