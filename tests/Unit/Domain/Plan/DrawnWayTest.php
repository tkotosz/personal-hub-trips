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
        $way = self::way([
            ...self::points(0.0, 3.0, 0.02),
            ...self::points(3.1, 5.0, 0.1, 0.0),
            ...self::points(5.1, 6.1, 0.02),
        ]);

        // the steps down to the water and up again are on land
        self::assertEqualsWithDelta(3000 + 1000 + 200, $way->meters, 2);
    }

    public function testAFerryIsDrawnAroundTheLand(): void
    {
        $at = static fn (float $km, float $north): array => [47.0 + $north / 111.195, 20.0 + $km / 75.834, 0.0];
        $sea = [];
        for ($km = 3.08; $km < 23.0; $km += 0.08) {
            $sea[] = $at($km, 2.0 * sin(($km - 3.0) / 20.0 * M_PI));
        }
        $land = static fn (float $from): array => array_map(
            static fn (int $i): array => [...array_slice($at($from + $i * 0.02, 0.0), 0, 2), 5.0],
            range(0, 150),
        );

        $way = self::way([...$land(0.0), ...$sea, ...$land(23.1)]);

        $line = EncodedLine::read($way->line);
        $north = (max([47.0, ...array_column($line, 0)]) - 47.0) * 111.195;
        self::assertEqualsWithDelta(2.0, $north, 0.05, 'the bend is there');
        $onBoard = max([0, ...array_count_values($way->alongMeters)]);
        self::assertGreaterThan(18, $onBoard, 'a point about every kilometer');
        self::assertLessThan(25, $onBoard);
        self::assertLessThanOrEqual(DrawnWay::MOST_POINTS, count($line));
    }

    public function testALongStepDoesNotCostPoints(): void
    {
        // a point every 110 or 190 meters, where the page would take one every 168
        $points = [];
        for ($i = 0, $km = 0.0; $km < 100.0; $i++, $km += $i % 2 === 0 ? 0.11 : 0.19) {
            $points[] = [...InventedTrail::at($km), 50.0];
        }

        self::assertGreaterThan(540, count(self::way($points)->alongMeters));
    }

    public function testAShortRoadAtTheHeightOfTheSeaIsNone(): void
    {
        $way = self::way([
            ...self::points(0.0, 1.0, 0.02),
            ...self::points(1.1, 2.0, 0.1, 0.0),
            ...self::points(2.1, 3.0, 0.02),
        ]);

        self::assertEqualsWithDelta(3000, $way->meters, 2);
    }

    /** @return iterable<string, array{list<array{float, float, float}>, float}> */
    public static function flatLand(): iterable
    {
        $points = [];
        for ($i = 0, $km = 0.0; $km < 70.0; $i++, $km += 0.03 + 0.016 * ($i % 6)) {
            $points[] = [...InventedTrail::at($km), (float) ($i % 13 === 0)];
        }

        yield 'a point every 80 meters, all at the height of the sea' => [self::points(0.0, 20.0, 0.08, 0.0), 20_000];
        yield 'points at all distances, a few of them a meter higher' => [$points, 70_000];
        yield 'some of it at the height of the sea' => [
            [...self::points(0.0, 10.0, 0.08), ...self::points(10.08, 20.0, 0.08, 0.0)],
            20_000,
        ];
    }

    /** @param list<array{float, float, float}> $points */
    #[DataProvider('flatLand')]
    public function testARideOnFlatLandByTheSeaIsNoFerry(array $points, float $meters): void
    {
        self::assertEqualsWithDelta($meters, self::way($points)->meters, 100);
    }

    public function testAFileWithFewPointsHasNoFerryBetweenEachTwo(): void
    {
        self::assertEqualsWithDelta(33_000, self::way(self::points(0.0, 33.0, 1.1))->meters, 10);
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

    /** @return list<array{float, float, float}> */
    private static function points(float $from, float $to, float $step = 0.5, float $height = 50.0): array
    {
        return array_map(
            static fn (int $i): array => [...InventedTrail::at($from + $i * $step), $height],
            range(0, (int) round(($to - $from) / $step)),
        );
    }
}
