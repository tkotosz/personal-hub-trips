<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ShowAdventures\ReadModel\ListedAdventure;
use App\Application\ShowTrail\Data\OnTrail;
use App\Application\ShowTrail\ReadModel\ShownOuting;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrail\ReadModel\TrailPhoto;
use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\Day;
use App\Domain\EncodedLine;
use App\Domain\Plan\PlannedTrip;
use App\Domain\StageProgress;
use App\Domain\TrailLine;
use App\Domain\TrailStamp;
use App\Domain\Words;

/** A trail's page as the schema's type `Trail`, and the list of trips and trails as `Adventure`. */
final readonly class TrailFields
{
    private function __construct()
    {
    }

    /** @return array<string, mixed> */
    public static function adventure(ListedAdventure $listed): array
    {
        return [
            'id' => $listed->id->asString(),
            'name' => $listed->name->asString(),
            'trail' => $listed->trail === null ? null : [
                'kind' => $listed->trail->kind->value,
                'distanceMeters' => $listed->trail->meters,
                'doneMeters' => $listed->trail->progress->doneMeters(),
                'stageCount' => count($listed->trail->progress->stages),
                'doneStageCount' => $listed->trail->progress->doneStages(),
            ],
            'from' => $listed->from?->asString(),
            'to' => $listed->to?->asString(),
            'state' => $listed->state->value,
            'cover' => $listed->cover === null ? null : TripFields::pictures($listed->cover),
            'isShared' => $listed->isShared,
            'isOnSite' => $listed->isOnSite,
            'isPlanned' => $listed->isPlanned,
        ];
    }

    /** @return array<string, mixed> */
    public static function trail(ShownTrail $shown): array
    {
        $trail = $shown->trail;
        $line = $shown->line;

        return [
            'id' => $trail->id->asString(),
            'name' => $trail->name->asString(),
            'kind' => $trail->kind->value,
            'state' => $shown->progress->state()->value,
            'timeZone' => $trail->zone->asString(),
            'text' => $trail->text->orNull(),
            'distanceMeters' => $line->meters(),
            'officialMeters' => $trail->officialMeters,
            'doneMeters' => $shown->progress->doneMeters(),
            'cover' => $shown->cover === null ? null : TripFields::pictures($shown->cover),
            'stages' => array_map(self::stage(...), $shown->progress->stages),
            'stamps' => array_map(static fn (int $number, TrailStamp $stamp): array => [
                'name' => $stamp->name->asString(),
                'latitude' => $stamp->position->latitude,
                'longitude' => $stamp->position->longitude,
                'stage' => $line->stageAt($stamp->point)->number,
                'alongMeters' => $line->metersTo($stamp->point),
                'stampedOn' => $shown->stampedOn($number)?->asString(),
            ], array_keys($line->stamps), $line->stamps),
            'outings' => array_map(
                static fn (ShownOuting $outing): array => self::outing($outing, $line),
                $shown->outings,
            ),
            'planned' => array_map(static fn (PlannedTrip $trip): array => [
                'tripId' => $trip->id->asString(),
                'name' => $trip->name->asString(),
                'from' => $trip->period->first()->asString(),
                'to' => $trip->period->last()->asString(),
                'stages' => $trip->head->fields['stages'] ?? [],
            ], $shown->planned),
            'asked' => array_map(static fn (OnTrail $asked): array => [
                'id' => $asked->activity->id->asString(),
                'sport' => $asked->activity->sport,
                'name' => $asked->activity->name,
                'day' => Day::of($asked->activity->startedAt, $trail->zone)->asString(),
                'startedAt' => TripFields::time($asked->activity->startedAt),
                'distanceMeters' => $asked->activity->distanceMeters,
                'route' => $asked->activity->route,
                'share' => $asked->passage->share,
                'onTrailMeters' => $asked->passage->meters,
                'stages' => $asked->passage->stagesOf($line),
                'isLikely' => $asked->passage->isMostlyOnIt(),
            ], $shown->asked),
            'declined' => array_map(TripFields::leftOut(...), $shown->declined),
        ];
    }

    /** @return array<string, mixed> */
    private static function stage(StageProgress $progress): array
    {
        $stage = $progress->stage;

        return [
            'number' => $stage->number,
            'name' => $stage->name->asString(),
            'distanceMeters' => $stage->meters,
            'climbMeters' => $stage->climbMeters(),
            'isDone' => $progress->isDone(),
            'doneParts' => array_map(
                static fn (array $part): array => ['from' => $part[0], 'to' => $part[1]],
                $progress->parts(),
            ),
            'route' => EncodedLine::of(array_map(
                static fn (array $point): array => [$point[0], $point[1]],
                $stage->points,
            )),
            'heights' => array_column($stage->points, 2),
        ];
    }

    /** @return array<string, mixed> */
    private static function outing(ShownOuting $outing, TrailLine $line): array
    {
        return [
            'activity' => TripFields::activity(new ShownActivity($outing->activity, [])),
            'day' => $outing->day->asString(),
            'note' => $outing->note->orNull(),
            'stages' => $outing->stages,
            'onTrailMeters' => $outing->passage->meters,
            'towns' => array_map(TripFields::town(...), $outing->activity->towns),
            'summits' => array_map(TripFields::summit(...), $outing->activity->summits),
            'photos' => array_map(static fn (TrailPhoto $photo): array => [
                'photo' => TripFields::photo(new ShownPhoto($photo->photo, Words::none(), $photo->place)),
                'stage' => $photo->point === null ? null : $line->stageAt($photo->point)->number,
                'alongMeters' => $photo->point === null ? null : $line->metersTo($photo->point),
            ], $outing->photos),
            'photoCount' => $outing->photoCount,
            'arePhotosChosen' => $outing->arePhotosChosen,
            'mainPhotoId' => $outing->mainPhoto()?->photo->id->asString(),
            'tripId' => $outing->trip?->asString(),
        ];
    }
}
