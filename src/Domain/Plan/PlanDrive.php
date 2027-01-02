<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/**
 * A way around a day that is not ridden or walked, such as by train to where the day starts: how it is read.
 *
 * @phpstan-type Stop array{name: string, what: ?string, latitude: float, longitude: float}
 * @phpstan-type Drive array{name: string, by: string, stops: list<Stop>, minutes: ?int,
 *     distanceMeters: ?float, line: string}
 */
final class PlanDrive
{
    public const int MOST = 10;

    /** What kept plans and callers that don't say it mean is the first one. */
    private const array BY = ['CAR', 'TRAIN', 'BUS', 'FERRY'];
    private const int LEAST_STOPS = 2;
    private const int MOST_STOPS = 20;
    /** As far as one gets in the three days its minutes may be. */
    private const int LONGEST_METERS = 5_000_000;

    private function __construct()
    {
    }

    /** @return Drive */
    public static function read(Given $given): array
    {
        $line = $given->string('line') ?? '';
        if (PlanRoute::pointsOf($given, $line) === 1) {
            $given->wrong('line', 'INVALID', 'The line of a drive has at least 2 points, or is empty.');
        }

        return [
            'name' => $given->lineOf('name'),
            'by' => $given->choice('by', self::BY, self::BY[0]),
            'stops' => $given->each('stops', self::stop(...), self::MOST_STOPS, self::LEAST_STOPS),
            'minutes' => $given->number('minutes', 0, PlanVersion::LAST_MINUTE),
            'distanceMeters' => $given->amount('distanceMeters', 0, self::LONGEST_METERS),
            'line' => $line,
        ];
    }

    /** @return Stop */
    private static function stop(Given $given): array
    {
        return [
            'name' => $given->lineOf('name'),
            'what' => $given->line('what'),
            'latitude' => $given->amountOf('latitude', -90, 90),
            'longitude' => $given->amountOf('longitude', -180, 180),
        ];
    }
}
