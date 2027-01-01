<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The water the loop of a lake goes around, to see whether a way goes around it. It does when it has most of the water
 * inside, comes near most of the shore, and ends where it began.
 */
final readonly class Shore
{
    /** How much of the water a way has to have inside: a bay may be left out. */
    private const float INSIDE = 0.9;
    /** How much of the shore it has to come near: the loop may leave it for a while. */
    private const float NEAR = 0.75;
    /** How far apart its ends may be, as a share of the loop. */
    private const float APART = 0.15;
    /** What is near, as a share of the loop, and in meters at most. */
    private const float REACH = 0.1;
    private const float MOST_REACH = 4000.0;
    /** How many places on the water and on the shore are looked at, at least. */
    private const int PLACES = 60;
    /** The places on the water are on a grid: how many rows it has at first, and at most, for a narrow lake. */
    private const int ROWS = 12;
    private const int MOST_ROWS = 400;

    /**
     * @param list<array{float, list<float>}> $water places on it, in rows: how far north, and how far east each one is
     * @param list<array{float, float, ?int}> $places on the longest line of the shore
     * @param array{float, float, float, float} $box around the lake: its south, west, north and east
     */
    private function __construct(
        private FlatGround $ground,
        private float $loop,
        private float $reach,
        private array $water,
        private array $places,
        private array $box,
    ) {
    }

    public static function of(Lake $lake): self
    {
        $latitudes = array_column(array_merge(...array_map(EncodedLine::read(...), $lake->outline)), 0);
        $ground = FlatGround::at($latitudes === [] ? 0.0 : (min($latitudes) + max($latitudes)) / 2);
        $rings = array_map(static fn (string $line): FlatWay => FlatWay::along([$line], $ground), $lake->outline);
        $points = array_merge(...array_map(static fn (FlatWay $ring): array => $ring->points, $rings));
        $norths = array_column($points, 0);
        $easts = array_column($points, 1);
        // without an outline nothing is near
        $box = $norths === [] || $easts === []
            ? [INF, INF, -INF, -INF]
            : [min($norths), min($easts), max($norths), max($easts)];

        return new self(
            $ground,
            $lake->loopMeters,
            min(self::MOST_REACH, self::REACH * $lake->loopMeters),
            $points === [] ? [] : self::water($rings, $box),
            self::places($rings),
            $box,
        );
    }

    public function way(Activity ...$rides): FlatWay
    {
        return FlatWay::along(array_merge(...array_map(
            static fn (Activity $ride): array => $ride->route,
            array_values($rides),
        )), $this->ground);
    }

    /** The way from its first to its last point near the lake. Null when it never comes near. */
    public function cut(FlatWay $way): ?FlatWay
    {
        $south = $this->box[0] - $this->reach;
        $west = $this->box[1] - $this->reach;
        $north = $this->box[2] + $this->reach;
        $east = $this->box[3] + $this->reach;
        $first = $last = null;
        foreach ($way->points as $i => $point) {
            if ($point[0] > $south && $point[0] < $north && $point[1] > $west && $point[1] < $east) {
                $first ??= $i;
                $last = $i;
            }
        }

        return $first === null ? null : $way->part($first, $last);
    }

    /**
     * How far apart the ends of a way around the lake are, as a share of its loop.
     *
     * @return ?float null when the way does not go around
     */
    public function gap(FlatWay $way): ?float
    {
        $first = $way->points[0] ?? null;
        $last = array_last($way->points);
        if ($first === null || $last === null || $this->water === []) {
            return null;
        }
        $gap = hypot($last[0] - $first[0], $last[1] - $first[1]) / $this->loop;

        return $gap <= self::APART && $this->hasTheWaterInside($way) && $this->followsTheShore($way) ? $gap : null;
    }

    private function hasTheWaterInside(FlatWay $way): bool
    {
        $numbers = array_merge(...self::windings($this->water, $way));
        $inside = count(array_filter($numbers, static fn (int $number): bool => $number !== 0));

        return $inside / count($numbers) >= self::INSIDE;
    }

    private function followsTheShore(FlatWay $way): bool
    {
        $near = array_filter($this->places, fn (array $place): bool => $this->isNear($place, $way));

        return count($near) / count($this->places) >= self::NEAR;
    }

    /** @param array{float, float, ?int} $place */
    private function isNear(array $place, FlatWay $way): bool
    {
        $before = $way->points[0];
        foreach ($way->points as $point) {
            $north = $point[0] - $before[0];
            $east = $point[1] - $before[1];
            $placeNorth = $place[0] - $before[0];
            $placeEast = $place[1] - $before[1];
            $squared = $north * $north + $east * $east;
            $share = $squared > 0.0
                ? max(0.0, min(1.0, ($placeNorth * $north + $placeEast * $east) / $squared))
                : 0.0;
            if (($placeNorth - $share * $north) ** 2 + ($placeEast - $share * $east) ** 2 < $this->reach ** 2) {
                return true;
            }
            $before = $point;
        }

        return false;
    }

    /**
     * Places spread over the water: the finer the grid, the more of them are on a narrow lake.
     *
     * @param list<FlatWay> $rings
     * @param array{float, float, float, float} $box
     * @return list<array{float, list<float>}>
     */
    private static function water(array $rings, array $box): array
    {
        [$south, $west, $north, $east] = $box;
        $water = [];
        for ($rows = self::ROWS; $rows <= self::MOST_ROWS; $rows = (int) ($rows * 1.4)) {
            $norths = $easts = [];
            for ($i = 0; $i < $rows; $i++) {
                $norths[] = $south + ($north - $south) * ($i + 0.5) / $rows;
                $easts[] = $west + ($east - $west) * ($i + 0.5) / $rows;
            }
            $grid = array_map(static fn (float $north): array => [$north, $easts], $norths);
            $inside = [];
            foreach ($rings as $ring) {
                foreach (self::windings($grid, $ring) as $row => $numbers) {
                    foreach ($numbers as $i => $number) {
                        if ($number !== 0) {
                            $inside[$row][$i] = $easts[$i];
                        }
                    }
                }
            }
            $water = [];
            foreach ($inside as $row => $places) {
                $water[] = [$norths[$row], array_values($places)];
            }
            if (count($inside, COUNT_RECURSIVE) - count($inside) >= self::PLACES) {
                break;
            }
        }

        return $water;
    }

    /**
     * @param list<FlatWay> $rings
     * @return list<array{float, float, ?int}>
     */
    private static function places(array $rings): array
    {
        usort($rings, static fn (FlatWay $a, FlatWay $b): int => $b->meters() <=> $a->meters());
        $meters = ($rings[0] ?? null)?->meters() ?? 0.0;
        if ($meters <= 0.0) {
            return [];
        }
        $points = $rings[0]->inSteps($meters / self::PLACES)->points;

        return array_column(array_chunk($points, max(1, intdiv(count($points), self::PLACES))), 0);
    }

    /**
     * How many times a way goes around each place, once it is closed with a straight line. It is counted, not only
     * whether it does an odd number of times: what was ridden twice would cancel out.
     *
     * @param list<array{float, list<float>}> $rows of places
     * @return list<array<int, int>> for each place of each row
     */
    private static function windings(array $rows, FlatWay $way): array
    {
        $numbers = array_map(static fn (array $row): array => array_fill(0, count($row[1]), 0), $rows);
        $norths = array_column($rows, 0);
        foreach ($way->points as $i => $point) {
            $before = $way->points[$i - 1] ?? $way->points[count($way->points) - 1];
            foreach ($norths as $row => $north) {
                if (($before[0] <= $north) === ($point[0] <= $north)) {
                    continue;
                }
                $turn = $point[0] > $north ? 1 : -1;
                foreach ($rows[$row][1] as $place => $east) {
                    $side = ($point[1] - $before[1]) * ($north - $before[0])
                        - ($east - $before[1]) * ($point[0] - $before[0]);
                    if ($turn * $side > 0.0) {
                        $numbers[$row][$place] += $turn;
                    }
                }
            }
        }

        return $numbers;
    }
}
