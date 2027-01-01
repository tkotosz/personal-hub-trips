<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\DrawnLake;
use App\Domain\EncodedLine;
use App\Domain\Lake;
use App\Domain\LapFinder;
use App\Domain\SimplerLine;
use App\Domain\SiteSource;
use DateTimeImmutable;

/**
 * What the copies of a lake's page and of the list of the lakes for the owner's site have in common, every field named
 * here.
 */
final readonly class SiteLakeParts
{
    /** How far a drawn way may be from the real one: this share of the loop, and never less or more than that. */
    private const int SHARE_OF_LOOP = 4000;
    private const float LEAST_METERS = 5.0;
    private const float MOST_METERS = 30.0;

    /**
     * With the laps visitors may see, and no other: each of their rides was over for 24 hours, and none is kept off the
     * site. The sums, the fastest one and the way are made of those alone.
     */
    public static function seen(
        Lake $lake,
        SiteSource $source,
        LapFinder $finder,
        DateTimeImmutable $now,
    ): DrawnLake {
        return DrawnLake::of($lake, array_values(array_filter(
            $source->activities,
            static fn (Activity $ride): bool => !$ride->isOffSite && $ride->isLongOver($lake->zone, $now),
        )), $finder);
    }

    /** @return array{loopMeters: float, outline: list<string>, way: list<string>, sums: array<string, mixed>} */
    public static function drawing(Lake $lake, DrawnLake $drawn): array
    {
        $sums = $drawn->sums;
        $meters = max(self::LEAST_METERS, min(self::MOST_METERS, $lake->loopMeters / self::SHARE_OF_LOOP));

        return [
            'loopMeters' => (float) $lake->loopMeters,
            'outline' => $lake->outline,
            'way' => array_map(
                static fn (string $line): string => EncodedLine::of(SimplerLine::of(EncodedLine::read($line), $meters)),
                $drawn->way,
            ),
            'sums' => [
                'count' => $sums->count,
                'distanceMeters' => $sums->distanceMeters,
                'durationSeconds' => $sums->durationSeconds,
                'fastestSeconds' => $sums->fastestSeconds,
                'elevationGainMeters' => $sums->elevationGainMeters,
                'firstFrom' => self::day($sums->firstFrom),
                'firstTo' => self::day($sums->firstTo),
                'lastTo' => self::day($sums->lastTo),
                'rideMeters' => $sums->rideMeters,
            ],
        ];
    }

    private static function day(?Day $day): ?string
    {
        return $day?->asString();
    }
}
