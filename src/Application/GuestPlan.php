<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowPlan\ReadModel\ShownPlan;
use App\Domain\Day;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanHead;
use App\Domain\Plan\PlanRoute;
use App\Domain\Plan\PlanVersion;
use App\Domain\Share;

/**
 * What guests get of the plan of a shared trip, in the words the owner's page has for it. Every field is named here, as
 * in `GuestCopy`. Never in it: days off and days of work, whether the owner's site has the trip, ideas, what was left
 * behind, what is still open, the log, ids of the hub, and files that are no GPX.
 *
 * @phpstan-import-type Fields from PlanHead as Head
 * @phpstan-import-type Fields from PlanDay as DayFields
 * @phpstan-import-type Route from PlanRoute
 * @phpstan-import-type Version from PlanVersion
 */
final readonly class GuestPlan
{
    /** Before the id of a file that guests get as Garmin needs it: it is made when they ask for it. */
    public const string FOR_GARMIN = 'garmin:';

    private const array TODO = ['what', 'note', 'due', 'dueText', 'isHard', 'phone', 'isDone'];
    private const array TICKET = ['what', 'note', 'state'];
    private const array WEATHER = ['place', 'heightMeters', 'dayAndNight', 'coldestNight', 'dryDays'];
    private const array ROUTE = [
        'distanceMeters', 'climbMeters', 'line', 'alongMeters', 'heights', 'unpaved', 'facts', 'towns', 'points',
        'fileName',
    ];
    private const array DAY = [
        'kind', 'title', 'brief', 'lead', 'label', 'timeZone', 'chosen', 'timesNote', 'night', 'notes', 'warnings',
        'links', 'backup',
    ];
    private const array VERSION = ['name', 'times', 'endsThere', 'title', 'timesNote', 'night', 'goesWith'];
    private const array DRIVE = ['name', 'by', 'stops', 'minutes', 'distanceMeters'];
    private const array OTHER_WAY = ['name', 'when', 'minutes'];
    private const array SIGHT = [
        'name', 'where', 'text', 'url', 'latitude', 'longitude', 'alongMeters', 'offMeters', 'credit',
    ];

    /**
     * @param array<string, mixed> $content
     * @param array<string, string> $files its GPX files in the hub, by the name guests know them by; those of ways
     *     twice, once as they are for Garmin
     * @param list<array{number: int, sights: list<array{name: string, picture: ?string}>}> $sights with their
     *     pictures, WebP in Base64: most of a long plan, so the page asks for them later
     */
    private function __construct(public array $content, public array $files, public array $sights)
    {
    }

    /**
     * @param list<string> $gpx the files of the plan as a whole that are GPX
     * @param array<string, string> $pictures of the sights, by name
     */
    public static function of(ShownPlan $shown, Share $share, array $gpx, array $pictures): self
    {
        $head = $shown->plan->head->fields;
        $trip = $shown->trip->trip;
        $days = [];
        $sights = [];
        foreach ($trip->period->days as $index => $day) {
            $planned = $shown->plan->day($index + 1);
            $days[] = self::day($planned, $day, $share);
            $sights[] = ['number' => $planned->number, 'sights' => array_map(static fn (array $sight): array => [
                'name' => $sight['name'],
                'picture' => $sight['picture'] === null ? null : $pictures[$sight['picture']] ?? null,
            ], $planned->fields['sights'])];
        }
        $files = array_values(array_filter(
            $head['files'],
            static fn (array $file): bool => in_array($file['fileId'], $gpx, true),
        ));
        $ways = self::waysOf($shown);
        $ids = [
            ...array_column($files, 'fileId'),
            ...$ways,
            ...array_map(static fn (string $id): string => self::FOR_GARMIN . $id, $ways),
        ];

        return new self([
            'state' => $shown->trip->state->value,
            'distanceMeters' => $trip->meters(),
            'climbMeters' => $trip->climbMeters(),
            'rideDayCount' => $trip->rideDays(),
            'summary' => $head['summary'],
            'color' => $head['color'],
            'sleep' => $head['sleep'],
            'people' => $head['people'],
            'areDatesSettled' => $head['areDatesSettled'],
            'trail' => $shown->trip->trail?->asString(),
            'stages' => $shown->trip->trail === null ? [] : $head['stages'],
            'todos' => self::each($head['todos'], self::TODO),
            'tickets' => self::each($head['tickets'], self::TICKET),
            'weather' => self::each($head['weather'], self::WEATHER),
            'files' => array_map(static fn (array $file): array => [
                'name' => $file['name'],
                'note' => $file['note'],
                'file' => ['id' => self::nameOf($file['fileId'], $share)],
            ], $files),
            'days' => $days,
        ], array_combine(array_map(static fn (string $id): string => self::nameOf($id, $share), $ids), $ids), $sights);
    }

    /** @return array<string, mixed> */
    private static function day(PlanDay $planned, Day $day, Share $share): array
    {
        $fields = $planned->fields;

        return [
            'number' => $planned->number,
            'day' => $day->asString(),
            // of how it was changed a guest learns only whether anything is planned
            'isPlanned' => $planned->version > 0,
            ...self::only($fields, self::DAY),
            'route' => self::route($fields['route'], $share),
            'versions' => array_map(static fn (array $version): array => [
                ...self::only($version, self::VERSION),
                'route' => self::route($version['route'], $share),
            ], $fields['versions']),
            'drives' => self::each($fields['drives'], self::DRIVE),
            'otherWays' => array_map(static fn (array $way): array => [
                ...self::only($way, self::OTHER_WAY),
                'route' => self::route($way['route'], $share),
            ], $fields['otherWays']),
            'sights' => self::each($fields['sights'], self::SIGHT),
        ];
    }

    /**
     * @param ?Route $route
     * @return ?array<string, mixed>
     */
    private static function route(?array $route, Share $share): ?array
    {
        return $route === null ? null : [
            ...self::only($route, self::ROUTE),
            'file' => $route['fileId'] === null ? null : ['id' => self::nameOf($route['fileId'], $share)],
            'garminFile' => $route['fileId'] === null
                ? null
                : ['id' => self::nameOf(self::FOR_GARMIN . $route['fileId'], $share)],
        ];
    }

    /** @return list<string> the files of all ways of its days */
    private static function waysOf(ShownPlan $shown): array
    {
        $files = [];
        foreach (array_keys($shown->trip->trip->period->days) as $index) {
            $files = [...$files, ...array_column($shown->plan->day($index + 1)->ways(), 'fileId')];
        }

        return array_values(array_filter($files, is_string(...)));
    }

    /** The same in every copy of an address, and another one at another address. */
    private static function nameOf(string $file, Share $share): string
    {
        return substr(hash('sha256', $share->address->asString() . ' file ' . $file), 0, 32);
    }

    /**
     * @param list<array<string, mixed>> $all
     * @param list<string> $names
     * @return list<array<string, mixed>>
     */
    private static function each(array $all, array $names): array
    {
        return array_map(static fn (array $one): array => self::only($one, $names), $all);
    }

    /**
     * @param array<string, mixed> $of
     * @param list<string> $names
     * @return array<string, mixed>
     */
    private static function only(array $of, array $names): array
    {
        return array_intersect_key($of, array_flip($names));
    }
}
