<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\FlatGround;
use App\Domain\HubId;
use Safe\DateTimeImmutable;

/**
 * The way around Mirror Lake (`InventedLake`), 200 m from its shore, and rides along it: 2.9 km to the north from its
 * southwest corner, then to the east, the south and the west. Places on it are told by how many kilometers from there
 * they are, and go on with the next lap.
 */
final readonly class InventedLoop
{
    public const float KM = 11.6;
    private const float SIDE = self::KM / 4;
    private const float FROM_SHORE = 0.2;

    private function __construct()
    {
    }

    /** @return array{float, float} a place so many kilometers to the north and to the east of the corner of the lake */
    public static function at(float $north, float $east): array
    {
        return [
            10.0 + FlatGround::degreesNorth(1000 * $north),
            20.0 + FlatGround::at(10.0)->degreesEast(1000 * $east),
        ];
    }

    /** @return list<array{float, float}> from one place on it to another, backward when that one comes before */
    public static function along(float $from, float $to): array
    {
        $steps = max(1, (int) round(abs($to - $from) / 0.1));

        return array_map(
            static fn (int $step): array => self::place($from + ($to - $from) * $step / $steps),
            range(0, $steps),
        );
    }

    /**
     * A ride as long as its way, where something was recorded, at 20 km/h. It climbs 10 m a kilometer.
     *
     * @param string $startedAt such as 2026-05-01T09:00:00Z
     * @param list<array{float, float}> ...$lines
     */
    public static function ride(string $id, string $startedAt, array ...$lines): Activity
    {
        $meters = 0.0;
        foreach ($lines as $line) {
            foreach (array_slice($line, 1) as $i => [$latitude, $longitude]) {
                $meters += sqrt(FlatGround::at(10.0)->squaredMeters(
                    $latitude - $line[$i][0],
                    $longitude - $line[$i][1],
                ));
            }
        }

        return new Activity(
            HubId::fromTrusted($id),
            'cycling',
            "Ride $id",
            new DateTimeImmutable($startedAt),
            (int) round($meters * 0.18),
            $meters,
            $meters / 100,
            array_values(array_map(EncodedLine::of(...), $lines)),
            null,
            [],
            [],
        );
    }

    /** @return array{float, float} */
    private static function place(float $km): array
    {
        $km = fmod($km + self::KM, self::KM);
        $on = fmod($km, self::SIDE) - self::FROM_SHORE;
        $far = self::SIDE - self::FROM_SHORE;

        return match ((int) floor($km / self::SIDE)) {
            0 => self::at($on, -self::FROM_SHORE),
            1 => self::at($far, $on),
            2 => self::at($far - self::FROM_SHORE - $on, $far),
            default => self::at(-self::FROM_SHORE, $far - self::FROM_SHORE - $on),
        };
    }
}
