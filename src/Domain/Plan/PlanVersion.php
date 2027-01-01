<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\Period;

/**
 * One way a day can go, with its times: how it is read.
 *
 * @phpstan-import-type Route from PlanRoute
 * @phpstan-type Time array{at: int, kind: string, what: string, note: ?string, stay: ?string, alongMeters: ?int,
 *     beThereBy: ?int, wayMinutes: ?int, leaveFrom: ?int, readyAt: ?int, isRestOfRide: bool, arrivesAt: ?int,
 *     why: ?string, ifMissed: ?string, phone: ?string, source: ?string, doubt: ?string, opensAt: ?int}
 * @phpstan-type Night array{name: string, text: ?string, url: ?string, phone: ?string, season: ?string,
 *     isBooked: bool}
 * @phpstan-type Version array{name: string, times: list<Time>, endsThere: bool, title: ?string, timesNote: ?string,
 *     route: ?Route, night: ?Night, goesWith: list<array{day: int, version: int}>}
 */
final class PlanVersion
{
    public const int MOST = 10;
    /** Times go on after midnight, and a ferry may take two nights: minutes since the midnight a day began with. */
    public const int LAST_MINUTE = 3 * 1440;

    private const array KINDS = ['MOVING', 'FIXED', 'CLOSES', 'OPENS', 'AIM'];

    private function __construct()
    {
    }

    /**
     * @param list<Version> $kept those that are there already: one of this name keeps its line
     * @param ?GivenFiles $files null: it comes from the store
     * @return Version
     */
    public static function read(Given $given, array $kept, ?GivenFiles $files): array
    {
        $name = $given->lineOf('name');
        $before = array_find($kept, static fn (array $version): bool => $version['name'] === $name);
        $times = $given->each('times', self::time(...));
        foreach ($times as $i => $time) {
            if ($time['leaveFrom'] === $i || ($time['leaveFrom'] ?? 0) >= count($times)) {
                $given->mistaken(
                    ['times', (string) $i, 'leaveFrom'],
                    'INVALID',
                    'This is the place of another one in the list, counted from 0.',
                );
            }
        }

        return [
            'name' => $name,
            'times' => $times,
            'endsThere' => $given->flag('endsThere'),
            'title' => $given->line('title'),
            'timesNote' => $given->text('timesNote'),
            'route' => $given->one('route', static fn (Given $route): array
                => PlanRoute::read($route, $before['route'] ?? null, $files)),
            'night' => $given->one('night', self::night(...)),
            'goesWith' => $given->each('goesWith', static fn (Given $pairing): array => [
                'day' => $pairing->numberOf('day', 1, Period::LONGEST),
                'version' => $pairing->numberOf('version', 0, self::MOST - 1),
            ]),
        ];
    }

    /** @return Night */
    public static function night(Given $given): array
    {
        return [
            'name' => $given->lineOf('name'),
            'text' => $given->text('text'),
            'url' => $given->url('url'),
            'phone' => $given->phone('phone'),
            'season' => $given->line('season'),
            'isBooked' => $given->flag('isBooked'),
        ];
    }

    /** @return Time */
    private static function time(Given $given): array
    {
        $at = self::minute($given, 'at') ?? $given->missing('at', 0);
        $beThereBy = self::minute($given, 'beThereBy');
        if ($beThereBy !== null && $beThereBy > $at) {
            $given->wrong('beThereBy', 'INVALID', 'One has to be there by then, not later than it is.');
        }

        return [
            'at' => $at,
            'kind' => $given->choice('kind', self::KINDS, 'MOVING'),
            'what' => $given->lineOf('what'),
            'note' => $given->text('note'),
            'stay' => $given->line('stay'),
            'alongMeters' => $given->number('alongMeters', 0, PlanRoute::LONGEST_METERS),
            'beThereBy' => $beThereBy,
            'wayMinutes' => self::minute($given, 'wayMinutes'),
            'leaveFrom' => $given->number('leaveFrom', 0, 1000),
            'readyAt' => self::minute($given, 'readyAt'),
            'isRestOfRide' => $given->flag('isRestOfRide'),
            'arrivesAt' => self::minute($given, 'arrivesAt'),
            'why' => $given->line('why'),
            'ifMissed' => $given->text('ifMissed'),
            'phone' => $given->phone('phone'),
            'source' => $given->line('source'),
            'doubt' => $given->text('doubt'),
            'opensAt' => self::minute($given, 'opensAt'),
        ];
    }

    private static function minute(Given $given, string $name): ?int
    {
        return $given->number($name, 0, self::LAST_MINUTE);
    }
}
