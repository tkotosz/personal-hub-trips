<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Domain\Activity;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use LogicException;
use Safe\DateTimeImmutable;

/** Invented rides around Mirror Lake (`InventedLake`), 300 meters from its water, and the files it is made from. */
final readonly class InventedLap
{
    /** The corners of the way around it, from the southwest to the east. */
    private const array CORNERS = [[9.9973, 19.9973], [9.9973, 20.0257], [10.0252, 20.0257], [10.0252, 19.9973]];
    /** How many of its sides each way takes, from which corner. */
    private const array WAYS = [
        'around the lake' => [0, 4],
        'halfway around the lake' => [0, 2],
        'around the other half' => [2, 4],
        'along one side' => [1, 2],
        self::FROM_A_DOOR => [0, 4],
    ];
    /** The whole way around, with the way from a door in the south and back. */
    private const string FROM_A_DOOR = 'around the lake, from a door far away';
    private const array DOOR = [9.86, 20.01];
    /** Every ride near the lake stays north of that. */
    public const float SOUTH_OF_THE_LAKE = 9.98;
    /** How far to the north the lake of another file is. */
    private const float ELSEWHERE = 1.0;

    public static function ride(
        string $id,
        string $name,
        string $startedAt,
        int $minutes,
        float $km,
        string $way,
        string $sport = 'cycling',
        bool $isOffSite = false,
    ): Activity {
        $start = new DateTimeImmutable($startedAt);

        return new Activity(
            HubId::fromTrusted($id),
            $sport,
            $name,
            $start,
            60 * $minutes,
            1000.0 * $km,
            50.0,
            self::route($way),
            null,
            [],
            [],
            $start->modify("+$minutes minutes"),
            $isOffSite,
        );
    }

    /** Its shore 10 km around, a way around it, and a track that is none of both. */
    public static function gpx(bool $isElsewhere = false): string
    {
        $north = $isElsewhere ? self::ELSEWHERE : 0.0;
        $shore = [[10.0, 20.0], [10.0, 20.023], [10.0225, 20.023], [10.0225, 20.0], [10.0, 20.0]];

        return self::file(
            self::track('shore', $shore, $north),
            self::track('way', [...self::CORNERS, self::CORNERS[0]], $north),
            self::track('a ferry', [[10.0, 20.0], [10.0225, 20.023]], $north),
        );
    }

    public static function file(string ...$tracks): string
    {
        return '<?xml version="1.0"?><gpx xmlns="http://www.topografix.com/GPX/1/1" version="1.1">'
            . implode('', $tracks) . '</gpx>';
    }

    /** @param list<array{float, float}> $points */
    public static function track(string $name, array $points, float $north = 0.0): string
    {
        $written = '';
        foreach ($points as [$latitude, $longitude]) {
            $written .= sprintf('<trkpt lat="%.6F" lon="%.6F"/>', $latitude + $north, $longitude);
        }

        return "<trk><name>$name</name><trkseg>$written</trkseg></trk>";
    }

    /** @return list<string> */
    private static function route(string $way): array
    {
        if ($way === 'nobody knows where') {
            return [];
        }
        [$first, $last] = self::WAYS[$way] ?? throw new LogicException("There is no such way: $way");
        $line = array_map(static fn (int $corner): array => self::CORNERS[$corner % 4], range($first, $last));

        return [EncodedLine::of($way === self::FROM_A_DOOR ? [self::DOOR, ...$line, self::DOOR] : $line)];
    }
}
