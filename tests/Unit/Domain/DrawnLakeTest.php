<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\DrawnLake;
use App\Domain\DrawnLap;
use App\Domain\Lap;
use App\Domain\LapFinder;
use App\Domain\Span;
use App\Domain\TimeZone;
use App\Domain\Words;
use App\Tests\Support\InventedLake;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** The laps around a lake as they were ridden, which one is the fastest, and which way is drawn for the lake. */
final class DrawnLakeTest extends TestCase
{
    public function testALakeThatIsStillToRide(): void
    {
        $drawn = self::draw([], InventedLake::ride('r1', '2026-05-01T09:00:00Z'));

        self::assertSame([], $drawn->laps);
        self::assertSame(['suggested'], $drawn->way);
        self::assertSame(0, $drawn->sums->count);
        self::assertSame(0.0, $drawn->sums->distanceMeters);
        self::assertSame(0, $drawn->sums->durationSeconds);
        self::assertNull($drawn->sums->fastestSeconds);
        self::assertNull($drawn->sums->elevationGainMeters);
        self::assertNull($drawn->sums->firstFrom);
        self::assertNull($drawn->sums->lastTo);
        self::assertNull($drawn->sums->rideMeters);
    }

    public function testTheFastestIsOneOfADayThatNothingSpeaksAgainst(): void
    {
        $drawn = self::draw(
            [
                InventedLake::lap('gap')->notTheFastest(Words::fromTrusted('A gap')),
                InventedLake::lap('slow'),
                InventedLake::lap('first', 'second'),
                InventedLake::lap('fast'),
                InventedLake::lap('same'),
            ],
            // by the clocks there it is another day already
            InventedLake::ride('first', '2026-05-01T22:30:00Z', 10),
            InventedLake::ride('second', '2026-05-02T23:30:00Z', 10),
            InventedLake::ride('fast', '2026-05-04T09:00:00Z', 35, 80.0),
            InventedLake::ride('same', '2026-05-05T09:00:00Z', 35),
            InventedLake::ride('slow', '2026-05-06T09:00:00Z', 45),
            InventedLake::ride('gap', '2026-05-07T09:00:00Z', 30),
        );

        self::assertSame(
            ['Ride first', 'Ride fast', 'Ride same', 'Ride slow', 'Ride gap'],
            array_map(static fn (DrawnLap $lap): string => $lap->name(), $drawn->laps),
        );
        self::assertSame(
            [false, true, false, false, false],
            array_map(static fn (DrawnLap $lap): bool => $lap->isFastest, $drawn->laps),
        );
        self::assertCount(2, $drawn->laps[0]->days);
        self::assertSame('2026-05-01', $drawn->laps[0]->from()->asString());
        self::assertSame('2026-05-03', $drawn->laps[0]->to()->asString());
        self::assertSame(['way of slow'], $drawn->way, 'the last one that may be the fastest');

        $sums = $drawn->sums;
        self::assertSame([5, 72_000.0], [$sums->count, $sums->distanceMeters]);
        self::assertSame(60 * (20 + 35 + 35 + 45 + 30), $sums->durationSeconds);
        self::assertSame(60 * 35, $sums->fastestSeconds);
        self::assertSame(80.0, $sums->elevationGainMeters);
        self::assertSame(
            ['2026-05-01', '2026-05-03', '2026-05-07'],
            array_map(static fn (?Day $day): ?string => $day?->asString(), [
                $sums->firstFrom,
                $sums->firstTo,
                $sums->lastTo,
            ]),
        );
        self::assertNull($sums->rideMeters);
    }

    public function testWithoutAFastestOneTheLastOneSaysWhatWasClimbedAndWhereTheWayGoes(): void
    {
        $drawn = self::draw(
            [InventedLake::lap('r3', 'r4'), InventedLake::lap('r1', 'r2')],
            InventedLake::ride('r1', '2026-05-01T09:00:00Z'),
            InventedLake::ride('r2', '2026-05-02T09:00:00Z'),
            InventedLake::ride('r3', '2026-05-03T09:00:00Z'),
            InventedLake::ride('r4', '2026-05-04T09:00:00Z', climbed: 70.0),
        );

        self::assertNull($drawn->sums->fastestSeconds);
        self::assertSame(120.0, $drawn->sums->elevationGainMeters);
        self::assertSame(['way of r3', 'way of r4'], $drawn->way);
    }

    public function testWhatWasClimbedIsNotSaidWhenItIsNotKnownOfOneRide(): void
    {
        $drawn = self::draw(
            [InventedLake::lap('r1', 'r2')],
            InventedLake::ride('r1', '2026-05-01T09:00:00Z'),
            InventedLake::ride('r2', '2026-05-01T12:00:00Z', climbed: null),
        );

        self::assertNull($drawn->sums->elevationGainMeters);
        self::assertSame(60 * 80, $drawn->sums->fastestSeconds, 'two rides of one day');
    }

    public function testALapWithARideThatIsNotThereIsLeftOutAndOneTheOwnerSaidNoToStandsApart(): void
    {
        $drawn = self::draw(
            [InventedLake::lap('r1', 'gone'), InventedLake::leftOut('r2'), InventedLake::leftOut('gone')],
            InventedLake::ride('r1', '2026-05-01T09:00:00Z'),
            InventedLake::ride('r2', '2026-05-02T09:00:00Z'),
        );

        self::assertSame([], $drawn->laps);
        self::assertSame(['Ride r2'], array_map(static fn (DrawnLap $lap): string => $lap->name(), $drawn->leftOut));
        self::assertFalse($drawn->leftOut[0]->isFastest);
        self::assertSame(0, $drawn->sums->count);
    }

    /** Its ride is somewhere else than the lake. */
    public function testAPartOfARideThatIsNotFoundIsNoRecordAndNotForOthers(): void
    {
        $drawn = self::draw(
            [InventedLake::lap('r1'), InventedLake::lap('r2')->asPart()],
            InventedLake::ride('r1', '2026-05-01T09:00:00Z', 40),
            InventedLake::ride('r2', '2026-05-02T09:00:00Z', 30),
        );

        self::assertSame([true, false], array_map(static fn (DrawnLap $lap): bool => $lap->isFastest, $drawn->laps));
        self::assertTrue($drawn->laps[1]->found->isOffSite());
        self::assertSame(2, $drawn->sums->count);

        $others = $drawn->withoutLostParts();
        self::assertSame(['Ride r1'], array_map(static fn (DrawnLap $lap): string => $lap->name(), $others->laps));
        self::assertSame([1, 12_000.0], [$others->sums->count, $others->sums->distanceMeters]);

        $none = self::draw(
            [InventedLake::lap('r2')->asPart()],
            InventedLake::ride('r2', '2026-05-02T09:00:00Z', 30),
        )->withoutLostParts();
        self::assertSame([0, ['suggested']], [$none->sums->count, $none->way]);
    }

    public function testALapHasTheNameTheOwnerGaveItAndItsRidesSayTheRest(): void
    {
        $drawn = self::draw(
            [InventedLake::lap('r1', 'r2')->titled(Words::fromTrusted('In two days'))],
            InventedLake::ride('r1', '2026-05-01T09:00:00Z'),
            InventedLake::ride('r2', '2026-05-02T09:00:00Z', isOffSite: true),
        );

        self::assertSame('In two days', $drawn->laps[0]->name());
        self::assertTrue($drawn->laps[0]->found->isOffSite());
        self::assertNull($drawn->laps[0]->found->rideMeters());
        self::assertEquals(new Span(
            new DateTimeImmutable('2026-04-30T22:00:00Z'),
            new DateTimeImmutable('2026-05-02T22:00:00Z'),
        ), $drawn->laps[0]->found->spanOfChoice(TimeZone::fromTrusted('Europe/Paris')), 'its days by those clocks');
    }

    /** @param list<Lap> $laps */
    private static function draw(array $laps, Activity ...$activities): DrawnLake
    {
        return DrawnLake::of(InventedLake::with(...$laps), array_values($activities), new LapFinder());
    }
}
