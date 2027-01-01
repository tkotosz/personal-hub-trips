<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowLakes\ReadModel\ShownLap;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\Activity;
use App\Domain\LapSums;
use App\Domain\TimeZone;

/** A lake as the schema's type `Lake`, without where it is on the site. */
final readonly class LakeFields
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function lake(ShownLake $shown): array
    {
        $lake = $shown->lake;
        $lap = static fn (ShownLap $lap): array => self::lap($lap, $lake->zone);

        return [
            'id' => $lake->id->asString(),
            'name' => $lake->name->asString(),
            'loopMeters' => $lake->loopMeters,
            'timeZone' => $lake->zone->asString(),
            'text' => $lake->text->orNull(),
            'outline' => $lake->outline,
            'way' => $shown->drawn->way,
            'sums' => self::sums($shown->drawn->sums),
            'laps' => array_map($lap, $shown->laps),
            'leftOut' => array_map($lap, $shown->leftOut),
            'hasPage' => $lake->hasPage,
            'spot' => $lake->spot === null ? null : ['id' => $lake->spot->asString()],
        ];
    }

    /** @return array<string, mixed> */
    private static function sums(LapSums $sums): array
    {
        return [
            'count' => $sums->count,
            'distanceMeters' => $sums->distanceMeters,
            'durationSeconds' => $sums->durationSeconds,
            'fastestSeconds' => $sums->fastestSeconds,
            'elevationGainMeters' => $sums->elevationGainMeters,
            'firstFrom' => $sums->firstFrom?->asString(),
            'firstTo' => $sums->firstTo?->asString(),
            'lastTo' => $sums->lastTo?->asString(),
            'rideMeters' => $sums->rideMeters,
        ];
    }

    /** @return array<string, mixed> */
    private static function lap(ShownLap $shown, TimeZone $zone): array
    {
        $drawn = $shown->drawn;
        $span = $drawn->found->spanOfChoice($zone);

        return [
            'id' => $drawn->lap->id->asString(),
            'name' => $drawn->name(),
            'title' => $drawn->lap->title->orNull(),
            'from' => $drawn->from()->asString(),
            'to' => $drawn->to()->asString(),
            'dayCount' => count($drawn->days),
            'startsAt' => TripFields::time($span->from),
            'endsAt' => TripFields::time($span->to),
            'activityIds' => array_map(
                static fn (Activity $ride): string => $ride->id->asString(),
                $drawn->found->rides,
            ),
            'distanceMeters' => $drawn->found->distanceMeters,
            'durationSeconds' => $drawn->found->durationSeconds,
            'elevationGainMeters' => $drawn->found->elevationGainMeters,
            'rideMeters' => $drawn->found->rideMeters(),
            'route' => $drawn->found->route,
            'isFastest' => $drawn->isFastest,
            'notFastestBecause' => $drawn->lap->notFastest->orNull(),
            'isByHand' => $drawn->lap->isByHand,
            'isOffSite' => $drawn->found->isOffSite(),
            'photos' => array_map(static fn (ShownPhoto $photo): array => TripFields::photo($photo), $shown->photos),
            'photoCount' => $shown->photoCount,
        ];
    }
}
