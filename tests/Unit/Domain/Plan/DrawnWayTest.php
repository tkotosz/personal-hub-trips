<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Plan;

use App\Domain\EncodedLine;
use App\Domain\InvalidValue;
use App\Domain\Plan\DrawnWay;
use App\Tests\Support\InventedTrail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The way of a day out of the points of its file. */
final class DrawnWayTest extends TestCase
{
    public function testALongWayKeepsItsEndsAndHasNoMorePointsThanAPageNeeds(): void
    {
        $points = self::points(0.0, 100.0, 0.02);

        $way = self::way($points);

        $line = EncodedLine::read($way->line);
        self::assertCount(5001, $points);
        self::assertLessThanOrEqual(DrawnWay::MOST_POINTS, count($line));
        self::assertGreaterThan(500, count($line));
        self::assertSame([count($line), count($line)], [count($way->alongMeters), count($way->heights)]);
        self::assertEqualsWithDelta([$points[0][0], $points[0][1]], $line[0], 0.00001);
        self::assertEqualsWithDelta([$points[5000][0], $points[5000][1]], array_last($line), 0.00001);
        self::assertSame(0, $way->alongMeters[0]);
        self::assertEqualsWithDelta(100_000, array_last($way->alongMeters), 5);
        self::assertEqualsWithDelta(100_000, $way->meters, 5);
    }

    public function testAJumpIsAFerry(): void
    {
        $onThisSide = array_map(static fn (array $point): array => [$point[0], $point[1], 5.0], self::points(0.0, 3.0));

        $way = self::way([...$onThisSide, ...self::points(8.0, 9.0)]);

        self::assertEqualsWithDelta(4000, $way->meters, 1);
        self::assertSame(0, $way->climbMeters, 'nobody rode up from the one side to the other');
        $places = array_keys(array_filter($way->alongMeters, static fn (int $along): bool => abs($along - 3000) < 2));
        self::assertCount(2, $places, 'it leaves and lands at the same kilometer');
    }

    public function testALineOverTheSeaIsAFerry(): void
    {
        $sea = array_map(
            static fn (array $point): array => [$point[0], $point[1], 0.0],
            self::points(3.1, 5.0, 0.1),
        );

        $way = self::way([...self::points(0.0, 3.0), ...$sea, ...self::points(5.1, 6.1)]);

        // the steps down to the water and up again are on land
        self::assertEqualsWithDelta(3000 + 1000 + 200, $way->meters, 2);
    }

    public function testARoadAlongTheSeaIsNone(): void
    {
        $road = array_map(
            static fn (array $point, int $i): array => [$point[0], $point[1], in_array($i, [4, 5], true) ? 0.0 : 50.0],
            self::points(0.0, 1.0, 0.1),
            range(0, 10),
        );
        $track = array_map(
            static fn (array $point): array => [$point[0], $point[1], 0.0],
            self::points(1.05, 2.0, 0.05),
        );

        self::assertEqualsWithDelta(2000, self::way([...$road, ...$track])->meters, 2);
    }

    public function testSmallRisesAreNone(): void
    {
        $points = array_map(
            static fn (array $point, float $height): array => [$point[0], $point[1], $height],
            self::points(0.0, 2.0),
            [100.0, 104.0, 100.0, 104.0, 130.0],
        );

        self::assertSame(30, self::way($points)->climbMeters);
    }

    /** @return iterable<string, array{list<array{float, float, ?float}>, string}> */
    public static function none(): iterable
    {
        $far = [];
        for ($km = 0.0; $km < 300.0; $km += 5.0) {
            $far = [...$far, ...self::points($km, $km + 1)];
        }

        yield 'no points' => [[], 'NO_LINE'];
        yield 'one point' => [[[10.0, 20.0, 5.0]], 'NO_LINE'];
        yield 'not on earth' => [[[10.0, 20.0, 5.0], [95.0, 20.0, 5.0]], 'NO_LINE'];
        yield 'only a ferry' => [[[10.0, 20.0, 5.0], [11.0, 20.0, 5.0]], 'NO_LINE'];
        yield 'nothing but gaps' => [$far, 'NO_LINE'];
        yield 'a point without a height' => [[[10.0, 20.0, 5.0], [10.001, 20.0, null]], 'NO_HEIGHTS'];
        yield 'higher than any place' => [[[10.0, 20.0, 5.0], [10.001, 20.0, 99_999.0]], 'NO_HEIGHTS'];
    }

    /** @param list<array{float, float, ?float}> $points */
    #[DataProvider('none')]
    public function testWhatIsNoWay(array $points, string $code): void
    {
        $way = DrawnWay::along($points);

        self::assertInstanceOf(InvalidValue::class, $way);
        self::assertSame(['fileId', $code], [$way->field, $way->code]);
    }

    /** @param list<array{float, float, ?float}> $points */
    private static function way(array $points): DrawnWay
    {
        $way = DrawnWay::along($points);
        self::assertInstanceOf(DrawnWay::class, $way);

        return $way;
    }

    /** @return list<array{float, float, float}> at a height of 50 meters */
    private static function points(float $from, float $to, float $step = 0.5): array
    {
        return array_map(
            static fn (int $i): array => [...InventedTrail::at($from + $i * $step), 50.0],
            range(0, (int) round(($to - $from) / $step)),
        );
    }
}
