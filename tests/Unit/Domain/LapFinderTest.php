<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\FoundLap;
use App\Domain\Lake;
use App\Domain\LapFinder;
use App\Tests\Support\InventedLake;
use App\Tests\Support\InventedLoop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** What is a lap around a lake, and what only looks like one. */
final class LapFinderTest extends TestCase
{
    private const string LATER = '2026-06-01T12:00:00Z';

    /** @return iterable<string, array{list<list<array{float, float}>>}> the lines that were recorded */
    public static function wholeRides(): iterable
    {
        yield 'once around' => [[InventedLoop::along(0, 11.6)]];
        yield 'the other direction' => [[InventedLoop::along(11.6, 0)]];
        yield 'from another place' => [[InventedLoop::along(7, 18.6)]];
        yield 'not quite to its start' => [[InventedLoop::along(0, 10.2)]];
        yield 'some kilometers not recorded' => [[InventedLoop::along(0, 4), InventedLoop::along(6, 11.6)]];
        yield 'with a way there and back' => [[
            InventedLoop::along(0, 1),
            InventedLoop::along(1, 0),
            InventedLoop::along(0, 11.6),
        ]];
    }

    /** @param list<list<array{float, float}>> $lines */
    #[DataProvider('wholeRides')]
    public function testARideAroundTheLakeIsALapWithItsOwnNumbers(array $lines): void
    {
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', ...$lines);

        $laps = self::find([$ride]);

        self::assertEquals([self::whole($ride)], $laps);
        self::assertEquals($laps[0], self::measure($ride), 'the same once it is known');
    }

    /** A corner of the water is inside twice: an even number of times is not outside. */
    public function testWhatWasRiddenTwiceDoesNotCancelOut(): void
    {
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', [
            ...InventedLoop::along(0, 11.6),
            InventedLoop::at(0.9, -0.2),
            InventedLoop::at(0.9, 0.8),
            InventedLoop::at(-0.2, 0.8),
            InventedLoop::at(-0.2, -0.2),
        ]);

        self::assertEquals(
            [self::whole($ride)],
            self::find([$ride], InventedLake::named('Mirror Lake', 13_000)),
        );
    }

    /** @return iterable<string, array{list<array{float, float}>}> */
    public static function longerRides(): iterable
    {
        $far = InventedLoop::at(-20.0, -0.2);
        yield 'from far away and back' => [[$far, ...InventedLoop::along(0, 11.6), $far]];
        yield 'in passing, on the way to somewhere else' => [[
            $far,
            ...InventedLoop::along(0, 14.5),
            InventedLoop::at(30.0, 2.7),
        ]];
        yield 'one and a quarter laps' => [InventedLoop::along(0, 14.5)];
        yield 'two laps' => [InventedLoop::along(0, 23.2)];
        yield 'two laps, the other direction' => [InventedLoop::along(23.2, 0)];
    }

    /** @param list<array{float, float}> $line */
    #[DataProvider('longerRides')]
    public function testAPartOfALongerRideIsALapWithItsShareOfTheNumbers(array $line): void
    {
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', $line);

        $laps = self::find([$ride]);

        self::assertCount(1, $laps);
        self::assertSame([$ride], $laps[0]->rides);
        self::assertSame($ride->distanceMeters, $laps[0]->rideMeters());
        self::assertEqualsWithDelta(11_600.0, $laps[0]->distanceMeters, 200.0);
        self::assertEqualsWithDelta($laps[0]->distanceMeters * 0.18, $laps[0]->durationSeconds, 1.0);
        self::assertEqualsWithDelta($laps[0]->distanceMeters / 100, $laps[0]->elevationGainMeters, 0.1);
        self::assertCount(1, $laps[0]->route);
        foreach (EncodedLine::read($laps[0]->route[0]) as [$latitude]) {
            self::assertGreaterThan(9.98, $latitude, 'only the way around the lake is drawn');
        }
        self::assertEquals($laps[0], self::measure($ride), 'the same once it is known');
        self::assertEquals($laps[0], new LapFinder()->measure(InventedLake::with(), [$ride], isPart: true));
    }

    public function testOfAPartOnlyWhatWasRecordedIsDrawn(): void
    {
        $far = InventedLoop::at(-20.0, -0.2);

        $laps = self::find([InventedLoop::ride(
            'r1',
            '2026-05-01T09:00:00Z',
            [$far, ...InventedLoop::along(0, 4)],
            [...InventedLoop::along(6, 11.6), $far],
        )]);

        self::assertCount(1, $laps);
        self::assertCount(2, $laps[0]->route);
        $first = EncodedLine::read($laps[0]->route[0]);
        $second = EncodedLine::read($laps[0]->route[1]);
        self::assertEqualsWithDelta(InventedLoop::along(4, 4)[0], array_last($first), 0.00002);
        self::assertEqualsWithDelta(InventedLoop::along(6, 6)[0], $second[0], 0.00002);
    }

    public function testWhatWasClimbedOnAPartIsNotKnownWhenItIsNotKnownOfTheRide(): void
    {
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 23.2));

        self::assertNull(self::find([self::as($ride, 'cycling', null)])[0]->elevationGainMeters);
    }

    /** @return iterable<string, array{list<Activity>}> */
    public static function noLaps(): iterable
    {
        $far = InventedLoop::at(-20.0, -0.2);

        yield 'nothing was ridden' => [[]];
        yield 'nothing was recorded' => self::one();
        yield 'far from the lake' => self::one(array_map(
            static fn (array $place): array => [$place[0] + 1.0, $place[1]],
            InventedLoop::along(0, 11.6),
        ));
        yield 'half a lap, from far away and on' => self::one(
            [$far, ...InventedLoop::along(0, 5.8), InventedLoop::at(30.0, 2.7)],
        );
        yield 'half of it there and back' => self::one(
            [...InventedLoop::along(0, 5.8), ...InventedLoop::along(5.8, 0)],
        );
        yield 'half of it there and back, from far away' => self::one(
            [$far, ...InventedLoop::along(0, 5.8), ...InventedLoop::along(5.8, 0), $far],
        );
        yield 'its ends are too far apart' => self::one(InventedLoop::along(0, 9.3));
        // over a bridge: a quarter of the water is outside
        yield 'too little of the water inside' => self::one([
            InventedLoop::at(-0.2, -0.2),
            InventedLoop::at(2.7, -0.2),
            InventedLoop::at(2.7, 1.8),
            InventedLoop::at(-0.2, 1.8),
            InventedLoop::at(-0.2, -0.2),
        ]);
        yield 'a week of rides from home' => [array_map(static fn (int $day): Activity => InventedLoop::ride(
            "r$day",
            "2026-05-0{$day}T09:00:00Z",
            [...InventedLoop::along(0, $day % 2 === 0 ? 2 : -2), ...InventedLoop::along($day % 2 === 0 ? 2 : -2, 0)],
        ), range(1, 7))];
        yield 'on foot' => [[self::as(
            InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 11.6)),
            'hiking',
            100.0,
        )]];
    }

    /**
     * @param list<array{float, float}> ...$lines
     * @return array{list<Activity>}
     */
    private static function one(array ...$lines): array
    {
        return [[InventedLoop::ride('r1', '2026-05-01T09:00:00Z', ...$lines)]];
    }

    /** @param list<Activity> $rides */
    #[DataProvider('noLaps')]
    public function testWhatIsNoLap(array $rides): void
    {
        self::assertSame([], self::find($rides));
    }

    public function testRidesOnDaysInARowAreOneLap(): void
    {
        $rides = [
            InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 4)),
            InventedLoop::ride('r2', '2026-05-02T09:00:00Z', InventedLoop::along(4, 6)),
            InventedLoop::ride('r3', '2026-05-02T15:00:00Z', InventedLoop::along(6, 8)),
            InventedLoop::ride('r4', '2026-05-03T09:00:00Z', InventedLoop::along(8, 11.6)),
        ];

        self::assertEquals([self::whole(...$rides)], self::find($rides));
        self::assertEquals(self::whole(...$rides), self::measure(...$rides));
    }

    public function testADayWithoutARideEndsTheLap(): void
    {
        self::assertSame([], self::find([
            InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 6)),
            InventedLoop::ride('r2', '2026-05-03T09:00:00Z', InventedLoop::along(6, 11.6)),
        ]));
    }

    /** Else a lap would be kept without its last day. By the clocks there the day is over at 23:00 UTC. */
    public function testALapOfSeveralDaysIsFoundOnceTheDayAfterItIsOver(): void
    {
        $rides = [
            InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 6)),
            InventedLoop::ride('r2', '2026-05-02T09:00:00Z', InventedLoop::along(6, 11.6)),
        ];

        self::assertSame([], self::find($rides, now: '2026-05-03T22:59:00Z'));
        self::assertEquals([self::whole(...$rides)], self::find($rides, now: '2026-05-03T23:01:00Z'));
    }

    public function testAnotherRideIsAPartOfTheLapOnlyWhenItBringsTheEndsCloser(): void
    {
        $rides = [
            InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 5)),
            InventedLoop::ride('r2', '2026-05-02T09:00:00Z', InventedLoop::along(5, 10.2)),
        ];
        $closer = InventedLoop::ride('r3', '2026-05-03T09:00:00Z', InventedLoop::along(10.2, 11.6));
        $backAgain = InventedLoop::ride('r3', '2026-05-03T09:00:00Z', InventedLoop::along(10.2, 9.2));

        self::assertEquals([self::whole(...$rides, ...[$closer])], self::find([...$rides, $closer]));
        self::assertEquals([self::whole(...$rides)], self::find([...$rides, $backAgain]));
    }

    public function testTheNextRideBeginsNearWhereTheLastOneEnded(): void
    {
        $rides = static fn (float $northOfTheLoop): array => [
            InventedLoop::ride('r1', '2026-05-01T09:00:00Z', [
                ...InventedLoop::along(0, 4),
                InventedLoop::at(2.7 + $northOfTheLoop, 0.9),
            ]),
            InventedLoop::ride('r2', '2026-05-02T09:00:00Z', InventedLoop::along(4, 11.6)),
        ];

        self::assertCount(1, self::find($rides(1.9)));
        self::assertSame([], self::find($rides(2.1)));
    }

    public function testEveryLapIsFoundTheFirstOneFirst(): void
    {
        $laps = self::find([
            InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 6)),
            InventedLoop::ride('r2', '2026-05-02T09:00:00Z', InventedLoop::along(6, 11.6)),
            InventedLoop::ride('r3', '2026-05-03T09:00:00Z', InventedLoop::along(0, 11.6)),
            InventedLoop::ride('r4', '2026-05-04T09:00:00Z', InventedLoop::along(0, 23.2)),
        ]);

        self::assertSame(
            [['r1', 'r2'], ['r3'], ['r4']],
            array_map(static fn (FoundLap $lap): array => array_map(
                static fn (Activity $ride): string => $ride->id->asString(),
                $lap->rides,
            ), $laps),
        );
    }

    public function testARideIsComparedWithEveryLake(): void
    {
        $finder = new LapFinder();
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 11.6));
        $far = self::lakeOf([
            InventedLoop::at(60.0, 0.0),
            InventedLoop::at(60.0, 2.5),
            InventedLoop::at(62.5, 2.5),
            InventedLoop::at(60.0, 0.0),
        ]);
        $now = new DateTimeImmutable(self::LATER);

        self::assertSame([], $finder->find($far, [$ride], $now));
        self::assertEquals([self::whole($ride)], $finder->find(InventedLake::with(), [$ride], $now));
        self::assertSame([], $finder->find($far, [$ride], $now));
    }

    /** Only few places of a wide grid are on it. */
    public function testANarrowLake(): void
    {
        $lake = self::lakeOf([
            InventedLoop::at(0.0, 0.0),
            InventedLoop::at(4.0, 4.0),
            InventedLoop::at(4.05, 4.0),
            InventedLoop::at(0.05, 0.0),
            InventedLoop::at(0.0, 0.0),
        ]);
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', [
            InventedLoop::at(-0.2, 0.0),
            InventedLoop::at(3.8, 4.2),
            InventedLoop::at(4.2, 4.2),
            InventedLoop::at(0.2, -0.2),
            InventedLoop::at(-0.2, 0.0),
        ]);

        self::assertEquals([self::whole($ride)], self::find([$ride], $lake));
    }

    /** Both waters have to be inside. */
    public function testALakeOfTwoWaters(): void
    {
        $south = [
            InventedLoop::at(0.0, 0.0),
            InventedLoop::at(0.0, 2.5),
            InventedLoop::at(1.2, 2.5),
            InventedLoop::at(1.2, 0.0),
            InventedLoop::at(0.0, 0.0),
        ];
        $north = array_map(static fn (array $place): array => [$place[0] + 0.012, $place[1]], $south);
        $around = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 11.6));
        $between = InventedLoop::ride('r2', '2026-05-09T09:00:00Z', [
            InventedLoop::at(-0.2, -0.2),
            InventedLoop::at(1.25, -0.2),
            InventedLoop::at(1.25, 2.7),
            InventedLoop::at(-0.2, 2.7),
            InventedLoop::at(-0.2, -0.2),
            InventedLoop::at(0.1, -0.2),
        ]);

        self::assertEquals([self::whole($around)], self::find([$around, $between], self::lakeOf($south, $north)));
    }

    public function testNothingGoesAroundALineWithoutWater(): void
    {
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 11.6));
        $there = [InventedLoop::at(0.0, 0.0), InventedLoop::at(2.5, 2.5), InventedLoop::at(0.0, 0.0)];

        self::assertSame([], self::find([$ride], self::lakeOf($there)));
        self::assertSame([], self::find([$ride], self::lakeOf([])));
        self::assertSame([], self::find([$ride], self::lakeOf()));
    }

    public function testALapAddedByHandThatDoesNotGoAroundIsItsWholeRide(): void
    {
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', InventedLoop::along(0, 7));

        self::assertEquals(self::whole($ride), self::measure($ride));
    }

    /** @return iterable<string, array{Lake}> */
    public static function otherLoops(): iterable
    {
        yield 'another outline' => [self::lakeOf([
            InventedLoop::at(60.0, 0.0),
            InventedLoop::at(60.0, 2.5),
            InventedLoop::at(62.5, 2.5),
            InventedLoop::at(60.0, 0.0),
        ])];
        yield 'no outline' => [self::lakeOf()];
        yield 'another length, and all of the ride is a lap of it' => [InventedLake::named('Mirror Lake', 48_000)];
    }

    /** The rest of it says where the owner set out from. */
    #[DataProvider('otherLoops')]
    public function testAPartOfARideIsNeverTakenForAllOfIt(Lake $lake): void
    {
        $far = InventedLoop::at(-20.0, -0.2);
        $ride = InventedLoop::ride('r1', '2026-05-01T09:00:00Z', [$far, ...InventedLoop::along(0, 11.6), $far]);

        $lost = new LapFinder()->measure($lake, [$ride], isPart: true);

        self::assertSame([true, true, true], [$lost->isPart, $lost->isLostPart, $lost->isOffSite()]);
        self::assertSame($ride->distanceMeters, $lost->distanceMeters);
        self::assertEquals(self::whole($ride), new LapFinder()->measure($lake, [$ride], isPart: false));
    }

    /**
     * @param list<Activity> $rides
     * @return list<FoundLap>
     */
    private static function find(array $rides, ?Lake $lake = null, string $now = self::LATER): array
    {
        return new LapFinder()->find($lake ?? InventedLake::with(), $rides, new DateTimeImmutable($now));
    }

    private static function measure(Activity ...$rides): FoundLap
    {
        return new LapFinder()->measure(InventedLake::with(), array_values($rides), isPart: false);
    }

    /** @param list<array{float, float}> ...$outline */
    private static function lakeOf(array ...$outline): Lake
    {
        $lake = InventedLake::with();

        return new Lake(
            $lake->id,
            $lake->name,
            $lake->loopMeters,
            $lake->zone,
            $lake->text,
            $lake->hasPage,
            $lake->spot,
            array_values(array_map(EncodedLine::of(...), $outline)),
            [],
            $lake->createdAt,
        );
    }

    private static function as(Activity $ride, string $sport, ?float $climbed): Activity
    {
        return new Activity(
            $ride->id,
            $sport,
            $ride->name,
            $ride->startedAt,
            $ride->durationSeconds,
            $ride->distanceMeters,
            $climbed,
            $ride->route,
            null,
            [],
            [],
        );
    }

    private static function whole(Activity ...$rides): FoundLap
    {
        $sum = static fn (callable $of): int|float => array_sum(array_map($of, $rides));

        return new FoundLap(
            array_values($rides),
            false,
            $sum(static fn (Activity $ride): float => $ride->distanceMeters),
            $sum(static fn (Activity $ride): int => $ride->durationSeconds),
            $sum(static fn (Activity $ride): float => $ride->elevationGainMeters ?? 0.0),
            array_merge(...array_map(static fn (Activity $ride): array => $ride->route, array_values($rides))),
        );
    }
}
