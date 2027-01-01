<?php

declare(strict_types=1);

namespace App\Domain;

/** A way on ground taken as flat: how far north and how far east each of its points is, in meters. */
final readonly class FlatWay
{
    /**
     * @param list<array{float, float, ?int}> $points meters to the north and to the east, and the number of the line a
     *     point is on: null for one that was put in where nothing was recorded, from the end of a line to the next one
     */
    private function __construct(private FlatGround $ground, public array $points)
    {
    }

    /** @param list<string> $lines encoded ones (`EncodedLine`), one after the other */
    public static function along(array $lines, FlatGround $ground): self
    {
        $points = [];
        foreach ($lines as $number => $line) {
            foreach (EncodedLine::read($line) as [$latitude, $longitude]) {
                $points[] = [...$ground->meters($latitude, $longitude), $number];
            }
        }

        return new self($ground, $points);
    }

    public function meters(): float
    {
        return array_sum($this->steps());
    }

    /** @param array{float, float, ?int} $place as its points are: whether it comes closer to it than so many meters */
    public function isNear(array $place, float $meters): bool
    {
        $before = null;
        foreach ($this->points as $point) {
            $before ??= $point;
            $north = $point[0] - $before[0];
            $east = $point[1] - $before[1];
            $placeNorth = $place[0] - $before[0];
            $placeEast = $place[1] - $before[1];
            $squared = $north * $north + $east * $east;
            $share = $squared > 0.0
                ? max(0.0, min(1.0, ($placeNorth * $north + $placeEast * $east) / $squared))
                : 0.0;
            if (($placeNorth - $share * $north) ** 2 + ($placeEast - $share * $east) ** 2 < $meters ** 2) {
                return true;
            }
            $before = $point;
        }

        return false;
    }

    /** @return list<float> how far each point is from the one before, 0 for the first one */
    public function steps(): array
    {
        $steps = [];
        foreach ($this->points as $i => $point) {
            $before = $this->points[$i - 1] ?? $point;
            $steps[] = hypot($point[0] - $before[0], $point[1] - $before[1]);
        }

        return $steps;
    }

    /** With points put in, in equal steps: none of them is as long as two of these. Its own points stay. */
    public function inSteps(float $meters): self
    {
        $points = [];
        foreach ($this->steps() as $i => $step) {
            $point = $this->points[$i];
            $before = $this->points[$i - 1] ?? $point;
            $count = (int) floor($step / $meters);
            for ($n = 1; $n < $count; $n++) {
                $points[] = [
                    $before[0] + ($point[0] - $before[0]) * $n / $count,
                    $before[1] + ($point[1] - $before[1]) * $n / $count,
                    $before[2] === $point[2] ? $point[2] : null,
                ];
            }
            $points[] = $point;
        }

        return new self($this->ground, $points);
    }

    /** From one of its points to another, both included. */
    public function part(int $from, int $to): self
    {
        return new self($this->ground, array_slice($this->points, $from, $to - $from + 1));
    }

    /** @return list<string> encoded (`EncodedLine`), without what was not recorded */
    public function lines(): array
    {
        $lines = [];
        foreach ($this->points as [$north, $east, $line]) {
            if ($line !== null) {
                $lines[$line][] = [FlatGround::degreesNorth($north), $this->ground->degreesEast($east)];
            }
        }

        return array_values(array_map(
            EncodedLine::of(...),
            array_filter($lines, static fn (array $line): bool => count($line) > 1),
        ));
    }
}
