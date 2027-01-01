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

        self::assertCount(Recording::HEIGHTS, $heights);
        self::assertSame([100, 200, 300, 0], [$heights[0], $heights[33], $heights[66], $heights[99]]);
        self::assertSame(300, max($heights));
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
        self::assertSame([$start->getTimestamp(), 0.0, 20.0], $places[0]);
        self::assertSame([$start->getTimestamp() + 999 * 60, 9.99, 20.0], $places[499]);
    }

    public function testItEndsWithTheLastThingRecordedAlsoWhereItIsNotKnownWhere(): void
    {
        self::assertEquals(self::time('11:30'), Recording::of([
            self::point('09:00', 1.0, null),
            self::point('10:00', 2.0, null),
            new TrackPoint(self::time('11:30'), null, 100.0),
        ])->end);
        self::assertNull(Recording::of([])->end);
        $place = [self::time('10:00')->getTimestamp(), 1.0, 20.0];
        $old = Recording::fromStore([], [$place], null);
        self::assertEquals(self::time('10:00'), $old->end, 'kept before its end was');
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
