<?php

declare(strict_types=1);

namespace App\Domain;

/** A line with fewer points that is nowhere farther from the first one than so many meters (Douglas and Peucker). */
final class SimplerLine
{
    /** How far the drawing of a loop may be from the real one: this share of it, and never less or more than that. */
    private const int SHARE_OF_LOOP = 4000;
    private const float LEAST_METERS = 5.0;
    private const float MOST_METERS = 30.0;

    private function __construct()
    {
    }

    /**
     * As exact as the drawing of a loop that long needs: the water of a lake, and a way around it.
     *
     * @param list<array{float, float}> $line latitudes and longitudes
     * @return list<array{float, float}> both of its ends among them
     */
    public static function ofLoop(array $line, int $loopMeters): array
    {
        return self::of($line, max(self::LEAST_METERS, min(self::MOST_METERS, $loopMeters / self::SHARE_OF_LOOP)));
    }

    /**
     * @param list<array{float, float}> $line latitudes and longitudes
     * @return list<array{float, float}> both of its ends among them
     */
    public static function of(array $line, float $meters): array
    {
        $last = count($line) - 1;
        if ($last < 2) {
            return $line;
        }
        $stays = [0 => true, $last => true];
        $parts = [[0, $last]];
        while ($parts !== []) {
            [$from, $to] = array_pop($parts);
            $farthest = null;
            $most = $meters ** 2;
            for ($i = $from + 1; $i < $to; $i++) {
                $squared = self::squaredMeters($line[$i], $line[$from], $line[$to]);
                if ($squared > $most) {
                    $most = $squared;
                    $farthest = $i;
                }
            }
            if ($farthest !== null) {
                $stays[$farthest] = true;
                $parts[] = [$from, $farthest];
                $parts[] = [$farthest, $to];
            }
        }

        return array_values(array_intersect_key($line, $stays));
    }

    /**
     * From a point to the way between two others.
     *
     * @param array{float, float} $point
     * @param array{float, float} $from
     * @param array{float, float} $to
     */
    private static function squaredMeters(array $point, array $from, array $to): float
    {
        $ground = FlatGround::at($point[0]);
        [$north, $east] = $ground->meters($to[0] - $from[0], $to[1] - $from[1]);
        [$pointNorth, $pointEast] = $ground->meters($point[0] - $from[0], $point[1] - $from[1]);
        $length = $north ** 2 + $east ** 2;
        $share = $length > 0.0
            ? max(0.0, min(1.0, ($pointNorth * $north + $pointEast * $east) / $length))
            : 0.0;

        return ($pointNorth - $share * $north) ** 2 + ($pointEast - $share * $east) ** 2;
    }
}
