<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\EncodedLine;
use App\Domain\InvalidValue;
use App\Domain\Position;

/**
 * The way of a day, of one of its versions, or another way: how it is read.
 *
 * @phpstan-type Point array{alongMeters: int, kind: string, name: string, latitude: float, longitude: float,
 *     offMeters: ?int, opening: ?string, note: ?string, url: ?string}
 * @phpstan-type Elsewhere array{name: string, latitude: float, longitude: float}
 * @phpstan-type Route array{distanceMeters: float, climbMeters: int, line: string, alongMeters: list<int>,
 *     heights: list<int>, unpaved: list<array{fromMeters: int, toMeters: int}>,
 *     facts: list<array{name: string, value: string}>, towns: list<array{alongMeters: int, name: string}>,
 *     points: list<Point>, elsewhere: ?list<Elsewhere>, fileName: ?string, fileId: ?string}
 */
final class PlanRoute
{
    public const int LONGEST_METERS = 1_000_000;
    public const int FARTHEST_OFF_METERS = 100_000;

    private const int MOST_POINTS_OF_INTEREST = 400;
    private const int HIGHEST_METERS = 12_000;
    private const float SAME_DEGREES = 0.000_011;
    /** What of a place is worked out from the way. */
    private const array WORKED_OUT = ['alongMeters' => true, 'offMeters' => true];

    private function __construct()
    {
    }

    /** @return Route */
    public static function none(): array
    {
        return [
            'distanceMeters' => 0.0,
            'climbMeters' => 0,
            'line' => '',
            'alongMeters' => [],
            'heights' => [],
            'unpaved' => [],
            'facts' => [],
            'towns' => [],
            'points' => [],
            'elsewhere' => null,
            'fileName' => null,
            'fileId' => null,
        ];
    }

    /**
     * Given without a line, it is drawn from the file it is given with. Without both, the line that is there stays, and
     * without a file the file that is there. Given with a line, no way has to be in the file.
     *
     * A file that says where its places are is the only source of the way and of these: `elsewhere`, the places that
     * are not on the way, is null for any other.
     *
     * @param ?Route $kept what is there already
     * @param ?GivenFiles $files null: it comes from the store
     * @return Route
     */
    public static function read(Given $given, ?array $kept, ?GivenFiles $files): array
    {
        $file = $files?->ofWay($given, $kept['fileId'] ?? null);
        $stays = match (true) {
            $file?->way instanceof DrawnWay => self::drawn(null, $file),
            $given->has('line') => null,
            default => $kept,
        };
        // it would say how long the way is
        $isFileWrong = $given->isWrong('fileId') || $given->isWrong('gpx');
        $fileId = $file->id ?? $given->id('fileId') ?? ($given->has('fileId') ? null : $kept['fileId'] ?? null);
        $keptName = $fileId !== null && $fileId === ($kept['fileId'] ?? null) ? $kept['fileName'] ?? null : null;

        $line = self::line($given, $stays ?? self::none());
        $points = self::points($given);
        $source = match (true) {
            $files === null => null,
            $file instanceof GpxFile => $stays,
            $fileId !== null && $fileId === ($kept['fileId'] ?? null) => $kept,
            default => null,
        };
        $isFromFile = $source !== null && $source['elsewhere'] !== null;
        if ($isFromFile && $line['line'] !== $source['line']) {
            $given->wrong('line', 'FROM_FILE', 'The way comes from its GPX file: give another file for another way.');
        }
        if ($isFromFile && $points !== [] && !self::areSame($points, $source['points'])) {
            $given->wrong('points', 'FROM_FILE', 'The places come from the GPX file of the way: leave `points` out. '
                . 'To add, change or remove some, use changeTripPlanPlaces, or give another file.');
        }
        $elsewhere = $files === null && $given->has('elsewhere')
            ? $given->each('elsewhere', self::elsewhere(...))
            : null;

        return [
            'distanceMeters' => $given->amount('distanceMeters', 0, self::LONGEST_METERS)
                ?? $stays['distanceMeters']
                ?? ($isFileWrong ? 0.0 : $given->missing('distanceMeters', 0.0)),
            'climbMeters' => $given->number('climbMeters', 0, 100_000)
                ?? $stays['climbMeters']
                ?? ($isFileWrong ? 0 : $given->missing('climbMeters', 0)),
            ...$line,
            'unpaved' => $given->each('unpaved', self::stretch(...)),
            'facts' => $given->each('facts', static fn (Given $fact): array => [
                'name' => $fact->lineOf('name'),
                'value' => $fact->lineOf('value'),
            ]),
            'towns' => $given->each('towns', static fn (Given $town): array => [
                'alongMeters' => self::along($town, 'alongMeters'),
                'name' => $town->lineOf('name'),
            ]),
            'points' => $isFromFile ? $source['points'] : $points,
            'elsewhere' => $isFromFile ? $source['elsewhere'] : $elsewhere,
            'fileName' => $given->line('fileName') ?? $file->name ?? $keptName,
            'fileId' => $fileId,
        ];
    }

    /**
     * With a file and the way that is drawn from it, and its places when it says where they are. What else stands along
     * it stays as it was.
     *
     * @param ?Route $route null: there was no way yet
     * @return Route
     */
    public static function drawn(?array $route, GpxFile $file): array
    {
        return [
            ...$route ?? self::none(),
            ...$file->way instanceof DrawnWay ? [
                'distanceMeters' => $file->way->meters,
                'climbMeters' => $file->way->climbMeters,
                'line' => $file->way->line,
                'alongMeters' => $file->way->alongMeters,
                'heights' => $file->way->heights,
                'elsewhere' => $file->way->places?->elsewhere,
            ] : [],
            ...$file->way instanceof DrawnWay && $file->way->places !== null ? [
                'points' => $file->way->places->points,
            ] : [],
            'fileName' => $file->name,
            'fileId' => $file->id,
        ];
    }

    public static function along(Given $given, string $name): int
    {
        return $given->numberOf($name, 0, self::LONGEST_METERS);
    }

    /** @return ?int how many points the given `line` has; null when it is wrong, which is noted */
    public static function pointsOf(Given $given, string $line): ?int
    {
        $points = EncodedLine::read($line);
        $areOnEarth = array_all($points, static fn (array $point): bool
            => !Position::from($point[0], $point[1]) instanceof InvalidValue);
        if ($areOnEarth && count($points) <= DrawnWay::MOST_POINTS && EncodedLine::of($points) === $line) {
            return count($points);
        }
        $given->wrong('line', 'INVALID', sprintf(
            'A line is an encoded polyline (5 decimals, latitude first) of at most %d points, or empty.',
            DrawnWay::MOST_POINTS,
        ));

        return null;
    }

    /**
     * @param Route $stays when none is given
     * @return array{line: string, alongMeters: list<int>, heights: list<int>}
     */
    private static function line(Given $given, array $stays): array
    {
        $line = $given->string('line') ?? '';
        $alongMeters = $given->numbers('alongMeters', 0, self::LONGEST_METERS, DrawnWay::MOST_POINTS);
        $heights = $given->numbers('heights', -self::HIGHEST_METERS, self::HIGHEST_METERS, DrawnWay::MOST_POINTS);
        if (!$given->has('line')) {
            if ($alongMeters !== [] || $heights !== []) {
                $given->wrong('line', 'MISSING', 'alongMeters and heights come with their line.');
            }

            return [
                'line' => $stays['line'],
                'alongMeters' => $stays['alongMeters'],
                'heights' => $stays['heights'],
            ];
        }

        $points = self::pointsOf($given, $line);
        if ($points !== null && (count($alongMeters) !== $points || count($heights) !== $points)) {
            $given->wrong('line', 'NOT_AS_MANY', sprintf(
                'The line has %d points, alongMeters %d and heights %d: each has as many.',
                $points,
                count($alongMeters),
                count($heights),
            ));
        }

        return ['line' => $line, 'alongMeters' => $alongMeters, 'heights' => $heights];
    }

    /** @return array{fromMeters: int, toMeters: int} */
    private static function stretch(Given $given): array
    {
        $from = self::along($given, 'fromMeters');

        return ['fromMeters' => $from, 'toMeters' => $given->numberOf('toMeters', $from, self::LONGEST_METERS)];
    }

    /** @return list<Point> the first one along the way first */
    public static function points(Given $given): array
    {
        $points = $given->each('points', self::point(...), self::MOST_POINTS_OF_INTEREST);
        usort($points, static fn (array $a, array $b): int => $a['alongMeters'] <=> $b['alongMeters']);

        return $points;
    }

    /** @return list<string> */
    public static function kinds(): array
    {
        return array_map(static fn (PlaceKind $kind): string => $kind->inPlan(), PlaceKind::cases());
    }

    /** @return Elsewhere */
    public static function elsewhere(Given $given): array
    {
        return [
            'name' => $given->lineOf('name'),
            'latitude' => $given->amountOf('latitude', -90, 90),
            'longitude' => $given->amountOf('longitude', -180, 180),
        ];
    }

    /** Whether two latitudes or longitudes are one, to about a meter. */
    public static function areTheSame(float $degrees, float $other): bool
    {
        return abs($degrees - $other) < self::SAME_DEGREES;
    }

    /**
     * Whether the places are the same ones, wherever along the way each was said to be: that is worked out.
     *
     * @param list<Point> $given
     * @param list<Point> $points
     */
    private static function areSame(array $given, array $points): bool
    {
        $left = $points;
        foreach ($given as $one) {
            $same = array_find_key($left, static fn (array $point): bool
                => self::areTheSame($point['latitude'], $one['latitude'])
                && self::areTheSame($point['longitude'], $one['longitude'])
                && array_diff_key($point, self::WORKED_OUT) === [
                    ...array_diff_key($one, self::WORKED_OUT),
                    'latitude' => $point['latitude'],
                    'longitude' => $point['longitude'],
                ]);
            if ($same === null) {
                return false;
            }
            unset($left[$same]);
        }

        return $left === [];
    }

    /** @return Point */
    private static function point(Given $given): array
    {
        return [
            'alongMeters' => self::along($given, 'alongMeters'),
            'kind' => $given->choice('kind', self::kinds()),
            'name' => $given->lineOf('name'),
            'latitude' => $given->amountOf('latitude', -90, 90),
            'longitude' => $given->amountOf('longitude', -180, 180),
            'offMeters' => $given->number('offMeters', 0, self::FARTHEST_OFF_METERS),
            'opening' => $given->text('opening'),
            'note' => $given->text('note'),
            'url' => $given->url('url'),
        ];
    }
}
