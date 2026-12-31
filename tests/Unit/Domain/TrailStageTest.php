<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\TrailStage;
use App\Tests\Support\InventedTrail;
use PHPUnit\Framework\TestCase;

/** The points a stage is kept as. */
final class TrailStageTest extends TestCase
{
    public function testItsPointsAreTheSameDistanceApartWhateverTheFileHas(): void
    {
        // 1 km, most of its points in the first 100 meters
        $line = array_map(
            static fn (float $km): array => [...InventedTrail::at($km), 100.0 + 200 * $km],
            [0.0, 0.01, 0.02, 0.02, 0.1, 1.0],
        );

        $stage = self::stage($line);

        self::assertCount(11, $stage->points);
        self::assertEqualsWithDelta(1000.0, $stage->meters, 0.5);
        self::assertSame(range(100, 300, 20), array_column($stage->points, 2));
        self::assertSame(round($line[0][1], 5), $stage->points[0][1]);
        self::assertSame(round($line[5][1], 5), $stage->points[10][1]);
        self::assertEqualsWithDelta(InventedTrail::at(0.5)[1], $stage->points[5][1], 0.00002);
    }

    public function testAShortOneHasBothItsEnds(): void
    {
        self::assertCount(2, self::stage([[10.0, 20.0, 1.0], [10.0001, 20.0, 2.0]])->points);
    }

    public function testOnlyTheWaysUpAreClimbed(): void
    {
        $stage = self::stage(array_map(
            static fn (float $km, float $height): array => [...InventedTrail::at($km), $height],
            [0.0, 0.1, 0.2, 0.3],
            [100.0, 150.0, 120.0, 130.0],
        ));

        self::assertSame(60, $stage->climbMeters());
    }

    public function testWithoutAWayItIsNone(): void
    {
        $name = Name::fromTrusted('Gate');

        self::assertInstanceOf(InvalidValue::class, TrailStage::along(1, $name, []));
        self::assertInstanceOf(InvalidValue::class, TrailStage::along(1, $name, [[10.0, 20.0, 1.0]]));
        self::assertInstanceOf(
            InvalidValue::class,
            TrailStage::along(1, $name, [[10.0, 20.0, 1.0], [10.0, 20.0, 2.0]]),
        );
    }

    public function testOneAroundTheWorldManyTimesIsRefusedBeforeItIsCut(): void
    {
        $line = array_map(static fn (int $i): array => [0.0, $i % 2 === 0 ? 0.0 : 179.0, 1.0], range(0, 200));

        self::assertInstanceOf(InvalidValue::class, TrailStage::along(1, Name::fromTrusted('Gate'), $line));
    }

    /** @param list<array{float, float, float}> $line */
    private static function stage(array $line): TrailStage
    {
        $stage = TrailStage::along(1, Name::fromTrusted('Gate'), $line);
        self::assertInstanceOf(TrailStage::class, $stage);

        return $stage;
    }
}
