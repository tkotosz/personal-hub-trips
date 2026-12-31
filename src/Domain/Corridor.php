<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The ground within 150 meters of a trail, to see which activities were on it. The trail's points are sorted into cells
 * once, and an activity's way is looked up in them: hundreds of activities take a tenth of a second.
 */
final readonly class Corridor
{
    /** A recording is off by some meters, a route is drawn simpler, and a trail is moved now and then. */
    private const float METERS = 150.0;
    /** Longer than the corridor is wide: what is near a place is in its cell or in one next to it. */
    private const float CELL_METERS = 200.0;
    /** How closely the way of an activity is looked at. */
    private const float STEP_METERS = 50.0;
    /** More cells than there are from west to east. */
    private const int ROW = 10_000_000;

    /**
     * @param list<array{float, float, float}> $points of the trail: latitude, longitude, and the meters it stands for
     * @param list<array{float, float}> $stamps their latitudes and longitudes
     * @param array<int, list<int>> $pointsNear the numbers of the points near each cell
     * @param array<int, list<int>> $stampsNear those of the stamps
     * @param array{float, float} $cell its height and width in degrees
     */
    private function __construct(
        private array $points,
        private array $stamps,
        private array $pointsNear,
        private array $stampsNear,
        private array $cell,
    ) {
    }

    public static function of(TrailLine $line): self
    {
        $points = [];
        foreach ($line->stages as $stage) {
            foreach ($stage->points as [$latitude, $longitude]) {
                $points[] = [$latitude, $longitude, $stage->metersPerPoint()];
            }
        }
        $stamps = array_map(
            static fn (TrailStamp $stamp): array => [$stamp->position->latitude, $stamp->position->longitude],
            $line->stamps,
        );
        // a degree to the east is shortest where the trail is farthest from the equator: there a cell is just wide
        // enough, elsewhere it is wider
        $farthest = max(0.0, ...array_map(static fn (array $point): float => abs($point[0]), $points));
        $cell = [
            FlatGround::degreesNorth(self::CELL_METERS),
            FlatGround::at($farthest)->degreesEast(self::CELL_METERS),
        ];

        return new self($points, $stamps, self::sorted($points, $cell), self::sorted($stamps, $cell), $cell);
    }

    public function passageOf(Activity $activity): Passage
    {
        $on = $all = 0.0;
        $points = $stamps = [];
        foreach ($activity->route as $encoded) {
            $line = EncodedLine::read($encoded);
            foreach ($line as $i => [$latitude, $longitude]) {
                [$toLatitude, $toLongitude] = $line[$i + 1] ?? [$latitude, $longitude];
                $ground = FlatGround::at($latitude);
                $meters = sqrt($ground->squaredMeters($toLatitude - $latitude, $toLongitude - $longitude));
                $steps = max(1, (int) ceil($meters / self::STEP_METERS));
                for ($step = 0; $step < $steps; $step++) {
                    $north = $latitude + ($toLatitude - $latitude) * $step / $steps;
                    $east = $longitude + ($toLongitude - $longitude) * $step / $steps;
                    $cell = self::cell($north, $east, $this->cell);
                    $isOn = false;
                    foreach ($this->pointsNear[$cell] ?? [] as $number) {
                        $point = $this->points[$number];
                        if ($ground->squaredMeters($point[0] - $north, $point[1] - $east) <= self::METERS ** 2) {
                            $points[$number] = $point[2];
                            $isOn = true;
                        }
                    }
                    foreach ($this->stampsNear[$cell] ?? [] as $number) {
                        $stamp = $this->stamps[$number];
                        if ($ground->squaredMeters($stamp[0] - $north, $stamp[1] - $east) <= self::METERS ** 2) {
                            $stamps[$number] = true;
                        }
                    }
                    $all += $meters / $steps;
                    $on += $isOn ? $meters / $steps : 0.0;
                }
            }
        }
        ksort($points);
        ksort($stamps);

        return new Passage(
            $all > 0.0 ? $on / $all : 0.0,
            array_keys($points),
            array_sum($points),
            array_keys($stamps),
        );
    }

    /**
     * @param list<array{0: float, 1: float, 2?: float}> $places
     * @param array{float, float} $cell
     * @return array<int, list<int>> which of them are in a cell or in one next to it
     */
    private static function sorted(array $places, array $cell): array
    {
        $near = [];
        foreach ($places as $number => $place) {
            $here = self::cell($place[0], $place[1], $cell);
            for ($row = -1; $row <= 1; $row++) {
                for ($column = -1; $column <= 1; $column++) {
                    $near[$here + $row * self::ROW + $column][] = $number;
                }
            }
        }

        return $near;
    }

    /** @param array{float, float} $cell */
    private static function cell(float $latitude, float $longitude, array $cell): int
    {
        return (int) floor($latitude / $cell[0]) * self::ROW + (int) floor($longitude / $cell[1]);
    }
}
