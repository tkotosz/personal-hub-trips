<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Position;
use App\Domain\Recording;
use App\Domain\TrackPoint;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** What is kept of an activity's recording. */
final class RecordingTest extends TestCase
{
    public function testTheHeightsAreTheSameDistanceApart(): void
    {
        // fast at first: two thirds of the way in the first of three hours
        $heights = Recording::of([
            self::point('09:00', 0.0, 100.0),
            self::point('10:00', 2.0, 300.0),
            self::point('11:00', 2.5, 300.0),
            self::point('12:00', 3.0, 0.0),
        ])->heights;

        self::assertCount(496, $heights);
        self::assertSame([100, 200, 300, 0], [$heights[0], $heights[165], $heights[330], $heights[495]]);
        self::assertSame(300, max($heights));
    }

    public function testAHundredOfTheHeightsAreTheSameDistanceApartToo(): void
    {
        $hundred = Recording::hundredOf(range(0, 495));

        self::assertSame(range(0, 495, 5), $hundred);
        self::assertCount(100, $hundred);
        self::assertSame($hundred, Recording::hundredOf($hundred), 'what was kept before there were more');
        self::assertSame([], Recording::hundredOf([]));
    }

    public function testHowMuchOfTheWayWasDoneAtATime(): void
    {
        // out and back, with an hour at the far end
        $recording = Recording::of([
            self::point('09:00', 1.0, null),
            self::point('10:00', 2.0, null),
            self::point('11:00', 2.0, null),
            self::point('12:00', 1.0, null),
        ]);
        $share = static fn (string $time, ?float $latitude = null): ?float => $recording->shareAt(
            self::time($time),
            $latitude === null ? null : Position::fromTrusted($latitude, 20.0),
        );

        self::assertSame([0.0, 0.25, 0.5, 0.5, 0.75, 1.0], array_map(
            $share,
            ['09:00', '09:30', '10:00', '10:40', '11:30', '12:00'],
        ));
        self::assertSame(0.75, $share('11:30', 1.5), 'it came by there twice');
        self::assertSame(0.75, $share('11:30', 50.0), 'the time decides');
        self::assertSame([null, null], [$share('08:59'), $share('12:01')]);
        // 222 and 334 meters away
        self::assertSame([0.0, 1.0], [$share('08:59', 1.002), $share('12:01', 1.002)]);
        self::assertSame([null, null], [$share('08:59', 1.003), $share('12:01', 1.003)]);
    }

    public function testWithoutAWayNothingIsAlongIt(): void
    {
        $here = Position::fromTrusted(1.0, 20.0);

        self::assertNull(Recording::of([])->shareAt(self::time('09:00'), $here));
        self::assertNull(Recording::of([
            self::point('09:00', 1.0, null),
            self::point('10:00', 1.0, null),
        ])->shareAt(self::time('09:30'), $here));
    }

    public function testWithoutHeightsOrWithoutAWayThereAreNone(): void
    {
        self::assertSame([], Recording::of([])->heights);
        $flat = [self::point('09:00', 0.0, null), self::point('10:00', 1.0, null)];
        self::assertSame([], Recording::of($flat)->heights);
        $still = [self::point('09:00', 1.0, 90.0), self::point('10:00', 1.0, 95.0)];
        self::assertSame([], Recording::of($still)->heights);
        // indoors: heights, but nowhere
        self::assertSame([], Recording::of([
            new TrackPoint(self::time('09:00'), null, 100.0),
            new TrackPoint(self::time('10:00'), null, 110.0),
        ])->heights);
    }

    public function testWhereItWasAtATime(): void
    {
        $recording = Recording::of([
            self::point('09:00', 1.0, null),
            new TrackPoint(self::time('09:15'), null, 100.0),
            self::point('10:00', 2.0, null),
            self::point('10:00', 2.1, null),
            self::point('11:00', 2.1, null),
        ]);

        self::assertNull($recording->at(self::time('08:59')));
        self::assertSame(1.0, $recording->at(self::time('09:00'))?->latitude);
        self::assertSame(1.5, $recording->at(self::time('09:30'))?->latitude);
        self::assertSame(2.0, $recording->at(self::time('10:00'))?->latitude);
        self::assertSame(2.1, $recording->at(self::time('11:00'))?->latitude);
        self::assertNull($recording->at(self::time('11:01')));
        self::assertNull(Recording::of([])->at(self::time('09:00')));
    }

    public function testALongOneKeepsItsEndsAndFewerPlacesBetween(): void
    {
        $points = [];
        $start = self::time('09:00');
        for ($i = 0; $i < 1000; $i++) {
            $points[] = new TrackPoint($start->modify("+$i minutes"), Position::fromTrusted($i / 100, 20.0), null);
        }

        $places = Recording::of($points)->places;

        self::assertCount(500, $places);
        self::assertSame([$start->getTimestamp(), 0.0, 20.0, 0], $places[0]);
        // all of the way counts, also that between the places left out: 111.195 km a degree
        self::assertSame([$start->getTimestamp() + 999 * 60, 9.99, 20.0, 1110837], $places[499]);
    }

    public function testItEndsWithTheLastThingRecordedAlsoWhereItIsNotKnownWhere(): void
    {
        self::assertEquals(self::time('11:30'), Recording::of([
            self::point('09:00', 1.0, null),
            self::point('10:00', 2.0, null),
            new TrackPoint(self::time('11:30'), null, 100.0),
        ])->end);
        self::assertNull(Recording::of([])->end);
    }

    private static function point(string $time, float $latitude, ?float $elevation): TrackPoint
    {
        return new TrackPoint(self::time($time), Position::fromTrusted($latitude, 20.0), $elevation);
    }

    private static function time(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-05-01T$time:00Z");
    }
}
