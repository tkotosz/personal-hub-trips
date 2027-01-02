<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/**
 * Where the sights of a day are: each is a place of the same name in the GPX file of a way of the day.
 *
 * @phpstan-import-type Route from PlanRoute
 * @phpstan-type Place array{latitude: float, longitude: float, alongMeters: ?int, offMeters: ?int}
 */
final readonly class PlacesOfDay
{
    /** @param array<string, Place> $byName */
    private function __construct(private array $byName)
    {
    }

    /**
     * @param list<?Route> $ways those the day can go, the first one to say where a place is first
     * @param list<?Route> $otherWays a place that is only there is not on the way
     * @return ?self null when none of them has a file that says where its places are
     */
    public static function of(array $ways, array $otherWays): ?self
    {
        $isAny = false;
        $byName = [];
        foreach ([...$ways, ...$otherWays] as $i => $way) {
            if ($way === null || $way['elsewhere'] === null) {
                continue;
            }
            $isAny = true;
            foreach ([...$way['points'], ...$way['elsewhere']] as $place) {
                $isOnWay = $i < count($ways) && isset($place['alongMeters']);
                $byName[self::plain($place['name'])] ??= [
                    'latitude' => $place['latitude'],
                    'longitude' => $place['longitude'],
                    'alongMeters' => $isOnWay ? $place['alongMeters'] : null,
                    'offMeters' => $isOnWay ? $place['offMeters'] ?? null : null,
                ];
            }
        }

        return $isAny ? new self($byName) : null;
    }

    /** @return ?Place */
    public function called(string $name): ?array
    {
        return $this->byName[self::plain($name)] ?? null;
    }

    /** One name, with whichever apostrophe it is written. */
    public static function plain(string $name): string
    {
        return mb_strtolower(str_replace(["\u{2019}", "\u{2018}", '`'], "'", $name));
    }
}
