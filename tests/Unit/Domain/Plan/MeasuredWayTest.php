<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Plan;

use App\Domain\Plan\MeasuredWay;
use PHPUnit\Framework\TestCase;

/** Which pass is meant where a way comes along a place twice. The tests of github.com/tkotosz/gpx have the same. */
final class MeasuredWayTest extends TestCase
{
    private const float DEGREE_METERS = 111_195.08;

    public function testOnARoadThereAndBackTheOrderOfTheListTellsWhichPassIsMeant(): void
    {
        $way = MeasuredWay::of([[...self::line(0), ...array_slice(array_reverse(self::line(0)), 1)]]);

        self::assertSame([500, 1500], self::along($way, [500, 0], [1500, 0]));
        self::assertSame([500, 1500, 3000, 3800], self::along($way, [500, 0], [1500, 0], [1000, 0], [200, 0]));
        self::assertSame([2000], self::along($way, [2000, 0]), 'the turning point is passed once');
        self::assertSame([], self::along($way));
    }

    public function testWhereTheOrderTellsNothingTheNearerPassIsMeant(): void
    {
        $way = MeasuredWay::of([[...self::line(0), ...array_reverse(self::line(12))]]);

        self::assertSame([500], self::along($way, [500, -20]));
        self::assertSame([3512], self::along($way, [500, 30]));
        self::assertSame([500], self::along($way, [500, 6.2]), 'equally near, within a meter: the earlier one');
        self::assertSame([500, 1500], self::along($way, [500, 30], [1500, -20]), 'the order comes first');
    }

    /** @return list<array{float, float}> 2 km to the east, so many meters north of the equator */
    private static function line(float $north): array
    {
        return array_map(static fn (int $i): array => [
            $north / self::DEGREE_METERS,
            $i * 100 / self::DEGREE_METERS,
        ], range(0, 20));
    }

    /**
     * @param array{float, float} ...$places meters to the east and to the north
     * @return list<int>
     */
    private static function along(MeasuredWay $way, array ...$places): array
    {
        return array_map(static fn (array $pass): int => (int) round($pass['along']), $way->places(array_map(
            static fn (array $place): array => [$place[1] / self::DEGREE_METERS, $place[0] / self::DEGREE_METERS],
            array_values($places),
        )));
    }
}
