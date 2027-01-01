<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\Lake;
use App\Domain\Lap;
use App\Domain\Name;
use App\Domain\TimeZone;
use App\Domain\Words;
use App\Infrastructure\RandomUuid;
use Safe\DateTimeImmutable;

/** An invented lake, Mirror Lake near Northtown: a square of water 10 km around, and rides and laps around it. */
final readonly class InventedLake
{
    public const int LOOP_METERS = 11_000;

    private function __construct()
    {
    }

    public static function with(Lap ...$laps): Lake
    {
        return self::named('Mirror Lake', self::LOOP_METERS, ...$laps);
    }

    public static function named(string $name, int $loopMeters, Lap ...$laps): Lake
    {
        return new Lake(
            RandomUuid::next(),
            Name::fromTrusted($name),
            $loopMeters,
            TimeZone::fromTrusted('Europe/London'),
            Words::fromTrusted('Once around the water'),
            true,
            HubId::fromTrusted('spot-1'),
            [EncodedLine::of([[10.0, 20.0], [10.0, 20.023], [10.0225, 20.023], [10.0225, 20.0], [10.0, 20.0]])],
            ['suggested'],
            new DateTimeImmutable('2026-12-10T12:00:00Z'),
            array_values($laps),
        );
    }

    /** A lap nothing was said about, of these rides. */
    public static function lap(string ...$activities): Lap
    {
        return Lap::of(RandomUuid::next(), array_values(array_map(HubId::fromTrusted(...), $activities)), false, false);
    }

    public static function leftOut(string ...$activities): Lap
    {
        return self::lap(...$activities)->said(false);
    }

    /** @param string $startedAt such as 2026-05-01T09:00:00Z */
    public static function ride(
        string $id,
        string $startedAt,
        int $minutes = 40,
        ?float $climbed = 50.0,
        bool $isOffSite = false,
    ): Activity {
        return new Activity(
            HubId::fromTrusted($id),
            'cycling',
            "Ride $id",
            new DateTimeImmutable($startedAt),
            60 * $minutes,
            12_000.0,
            $climbed,
            ["way of $id"],
            null,
            [],
            [],
            isOffSite: $isOffSite,
        );
    }
}
