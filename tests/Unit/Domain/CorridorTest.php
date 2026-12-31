<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Activity;
use App\Domain\Corridor;
use App\Domain\DrawnStage;
use App\Domain\DrawnStamp;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\TrailLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** What is on a trail and what is beside it, wherever on earth. */
final class CorridorTest extends TestCase
{
    private const float DEGREE = 111_195.0;

    /** @return iterable<string, array{float, float}> */
    public static function places(): iterable
    {
        yield 'near the equator' => [0.0, 20.0];
        yield 'far north' => [68.0, 20.0];
        yield 'in the southwest' => [-41.0, -72.0];
    }

    /** The trail goes north, the way beside it too: only how far east it is differs. */
    #[DataProvider('places')]
    public function testAHundredFiftyMetersToEachSide(float $latitude, float $longitude): void
    {
        $corridor = Corridor::of(self::north($latitude, $longitude));
        $east = static fn (float $meters): float => $longitude + $meters / (self::DEGREE * cos(deg2rad($latitude)));

        foreach ([-140.0, 0.0, 140.0] as $meters) {
            $passage = $corridor->passageOf(self::walk([
                [$latitude, $east($meters)],
                [$latitude + 0.05, $east($meters)],
            ]));
            self::assertEqualsWithDelta(1.0, $passage->share, 0.001, "$meters m beside it");
            self::assertEqualsWithDelta(5560.0, $passage->meters, 160.0);
            self::assertTrue($passage->isMostlyOnIt());
        }
        foreach ([-165.0, 165.0, 400.0] as $meters) {
            $passage = $corridor->passageOf(self::walk([
                [$latitude, $east($meters)],
                [$latitude + 0.05, $east($meters)],
            ]));
            self::assertSame([0.0, [], 0.0], [$passage->share, $passage->points, $passage->meters], "$meters m");
        }
    }

    public function testATrailFromSouthToNorthIsFoundAllAlongIt(): void
    {
        // a degree to the east is half as long at its end as at its start
        $line = self::drawn([[0.0, 20.0, 1.0], [62.0, 20.0, 1.0]]);
        $corridor = Corridor::of($line);

        foreach ([1.0, 30.0, 61.0] as $latitude) {
            $beside = 20.0 + 130 / (self::DEGREE * cos(deg2rad($latitude)));
            $walk = self::walk([[$latitude, $beside], [$latitude + 0.02, $beside]]);
            self::assertEqualsWithDelta(1.0, $corridor->passageOf($walk)->share, 0.001, "at $latitude");
        }
    }

    public function testAPauseIsNoWay(): void
    {
        // recorded for 1 km, then again from 4 km on
        $activity = self::walk([[10.0, 20.0], [10.009, 20.0]], [[10.036, 20.0], [10.045, 20.0]]);

        $passage = Corridor::of(self::north(10.0, 20.0))->passageOf($activity);

        self::assertEqualsWithDelta(1.0, $passage->share, 0.001);
        self::assertEqualsWithDelta(2400.0, $passage->meters, 160.0);
    }

    public function testWithoutARouteItWasNowhere(): void
    {
        $passage = Corridor::of(self::north(10.0, 20.0))->passageOf(self::walk());

        self::assertSame([0.0, [], [], false], [
            $passage->share,
            $passage->points,
            $passage->stamps,
            $passage->touches(),
        ]);
    }

    public function testAStampBesideTheTrailIsReachedOnlyThere(): void
    {
        $line = self::drawn(
            [[10.0, 20.0, 1.0], [10.05, 20.0, 1.0]],
            [new DrawnStamp('Hut', 10.02, 20.004), new DrawnStamp('Gate', 10.0, 20.0)],
        );
        $corridor = Corridor::of($line);

        // the hut is 440 meters from the trail
        self::assertSame([0], $corridor->passageOf(self::walk([[10.0, 20.0], [10.05, 20.0]]))->stamps);
        self::assertSame([1], $corridor->passageOf(self::walk([[10.02, 20.0], [10.02, 20.004]]))->stamps);
    }

    private static function north(float $latitude, float $longitude): TrailLine
    {
        return self::drawn([[$latitude, $longitude, 1.0], [$latitude + 0.05, $longitude, 1.0]]);
    }

    /**
     * @param list<array{float, float, float}> $points
     * @param list<DrawnStamp> $stamps
     */
    private static function drawn(array $points, array $stamps = []): TrailLine
    {
        $line = TrailLine::drawn([new DrawnStage(1, 'Way', $points)], $stamps);
        self::assertInstanceOf(TrailLine::class, $line);

        return $line;
    }

    /** @param list<array{float, float}> ...$lines */
    private static function walk(array ...$lines): Activity
    {
        return new Activity(
            HubId::fromTrusted('a1'),
            'hiking',
            'Walk',
            new DateTimeImmutable('2026-05-01T09:00:00Z'),
            3600,
            4000.0,
            null,
            array_values(array_map(EncodedLine::of(...), $lines)),
            null,
            [],
            [],
        );
    }
}
