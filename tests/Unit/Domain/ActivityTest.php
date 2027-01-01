<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain;

use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\Recording;
use App\Domain\Span;
use App\Domain\TimeZone;
use App\Domain\TrackPoint;
use App\Tests\Support\InventedLake;
use PHPUnit\Framework\TestCase;
use Safe\DateTimeImmutable;

/** When an activity ended, and when the owner's site may say something of it. */
final class ActivityTest extends TestCase
{
    public function testItEndsWithItsRecordingAndWithoutOneAfterTheTimeItTook(): void
    {
        $activity = self::activity();

        self::assertEquals(new DateTimeImmutable('2026-05-02T08:00:00Z'), $activity->endingWith(
            Recording::of([new TrackPoint(new DateTimeImmutable('2026-05-02T08:00:00Z'), null, null)]),
        )->endedAt, 'with its pauses');
        $byHand = Recording::of([]);
        self::assertEquals(new DateTimeImmutable('2026-05-01T22:00:00Z'), $activity->endingWith($byHand)->endedAt);
        $short = Recording::of([new TrackPoint(new DateTimeImmutable('2026-05-01T21:00:00Z'), null, null)]);
        self::assertEquals(new DateTimeImmutable('2026-05-01T22:00:00Z'), $activity->endingWith($short)->endedAt);
        self::assertNull($activity->endingWith(null)->endedAt, 'nobody knows');
    }

    public function testItStaysOffTheSiteWhateverElseIsLearnedOfIt(): void
    {
        $ride = InventedLake::ride('r1', '2026-05-01T09:00:00Z', isOffSite: true);

        self::assertTrue($ride->reaching([], [])->isOffSite);
        self::assertTrue($ride->endingWith(null)->isOffSite);
    }

    public function testPhotosMayBeChosenForItFromItsWholeDay(): void
    {
        $activity = self::activity();
        $day = self::span('2026-05-01T00:00:00Z', '2026-05-02T00:00:00Z');

        self::assertEquals($day, self::choice($activity, 'UTC'), 'nobody knows when it ended');
        self::assertEquals($day, self::choice($activity->endingWith(Recording::of([])), 'UTC'));
    }

    public function testAroundMidnightPhotosMayBeChosenForItFromHalfAnHourBeforeUntilHalfAnHourAfterItEnded(): void
    {
        $activity = self::activity();
        $untilMorning = $activity->endingWith(
            Recording::of([new TrackPoint(new DateTimeImmutable('2026-05-02T08:00:00Z'), null, null)]),
        );

        self::assertEquals(
            self::span('2026-05-01T00:00:00Z', '2026-05-02T08:30:00Z'),
            self::choice($untilMorning, 'UTC'),
            'with its pauses',
        );
        self::assertEquals(
            self::span('2026-04-30T22:00:00Z', '2026-05-01T22:30:01Z'),
            self::choice($activity, 'Europe/Budapest'),
            'it ended at midnight by the clocks there',
        );
        self::assertEquals(
            self::span('2026-05-01T19:30:00Z', '2026-05-02T20:00:00Z'),
            self::choice($activity, 'Asia/Dubai'),
            'it began at midnight by the clocks there',
        );
    }

    public function testWhileItsEndIsNotKnownItIsNotOverUnlessItBeganLongAgo(): void
    {
        $unknown = self::activity();
        $known = $unknown->endingWith(Recording::of([]));

        self::assertFalse(self::isLongOver($unknown, '2026-05-15T19:59:59Z'));
        self::assertTrue(self::isLongOver($unknown, '2026-05-15T20:00:00Z'));
        self::assertFalse(self::isLongOver($known, '2026-05-02T23:59:59Z'), 'its day counts too');
        self::assertTrue(self::isLongOver($known, '2026-05-03T00:00:00Z'));
    }

    private static function choice(Activity $activity, string $zone): Span
    {
        return $activity->spanOfChoice(TimeZone::fromTrusted($zone));
    }

    private static function span(string $from, string $to): Span
    {
        return new Span(new DateTimeImmutable($from), new DateTimeImmutable($to));
    }

    private static function isLongOver(Activity $activity, string $now): bool
    {
        return $activity->isLongOver(TimeZone::fromTrusted('UTC'), new DateTimeImmutable($now));
    }

    /** From 20:00 on, two hours without its pauses. */
    private static function activity(): Activity
    {
        return new Activity(
            HubId::fromTrusted('a1'),
            'cycling',
            'Night ride',
            new DateTimeImmutable('2026-05-01T20:00:00Z'),
            7200,
            40_000.0,
            null,
            [],
            null,
            [],
            [],
        );
    }
}
