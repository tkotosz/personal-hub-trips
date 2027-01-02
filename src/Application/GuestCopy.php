<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Share;
use App\Domain\SharedPage;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\Weather;
use DateTimeImmutable;

/**
 * What guests get of a trip. Every field is named here, so nothing new reaches them by itself. Never in it: ids of the
 * hub (a photo has a name of its own for each address), activities left out, how many photos there are besides. Of a
 * trip of one day also when each activity ended, and how far along the way each photo was taken.
 */
final readonly class GuestCopy
{
    /** @param ?GuestPlan $plan null: none is shown */
    public static function of(ShownTrip $shown, Share $share, ?GuestPlan $plan): SharedPage
    {
        $trip = $shown->trip;
        $pictures = $clips = [];
        foreach ($share->withPhotos ? $shown->days : [] as $day) {
            foreach ($day->photos as $photo) {
                if ($photo->photo->largeFile !== null) {
                    $pictures[self::nameOf($photo, $share)] = $photo->photo->largeFile;
                }
                if ($photo->photo->clipFile !== null) {
                    $clips[self::nameOf($photo, $share)] = $photo->photo->clipFile;
                }
            }
        }

        return new SharedPage([
            'name' => $trip->name->asString(),
            'from' => $trip->period->first()->asString(),
            'to' => $trip->period->last()->asString(),
            'timeZone' => $trip->zone->asString(),
            'text' => $share->withNotes ? $trip->text->orNull() : null,
            'cover' => $share->withPhotos && $shown->cover !== null ? self::photo($shown->cover, $share) : null,
            'distanceMeters' => $shown->distanceMeters(),
            'elevationGainMeters' => $shown->elevationGainMeters(),
            'elevationLossMeters' => $shown->elevationLossMeters(),
            'newTownCount' => $shown->newTowns(),
            'newSummitCount' => $shown->newSummits(),
            'days' => array_map(
                static fn (int $index, ShownDay $day): array
                    => self::day($index + 1, $day, $share, $trip->isOneDay()),
                array_keys($shown->days),
                $shown->days,
            ),
            'plan' => $plan?->content,
        ], $pictures, $clips, $plan->files ?? [], $plan?->sights);
    }

    /** @return array<string, mixed> */
    private static function day(int $number, ShownDay $day, Share $share, bool $isOneDay): array
    {
        $longest = $day->longest();
        $main = $share->withPhotos ? $day->mainPhoto() : null;

        return [
            'number' => $number,
            'day' => $day->day->asString(),
            'title' => $day->title(),
            'note' => $share->withNotes ? $day->note->orNull() : null,
            'sport' => $longest?->sport,
            'distanceMeters' => $day->distanceMeters(),
            'durationSeconds' => $day->durationSeconds(),
            'elevationGainMeters' => $day->elevationGainMeters(),
            'elevationLossMeters' => $day->elevationLossMeters(),
            'activities' => array_map(static fn (ShownActivity $shown): array => [
                'sport' => $shown->activity->sport,
                'name' => $shown->activity->name,
                'startedAt' => self::time($shown->activity->startedAt),
                ...($isOneDay ? [
                    'endedAt' => $shown->activity->endedAt === null ? null : self::time($shown->activity->endedAt),
                ] : []),
                'durationSeconds' => $shown->activity->durationSeconds,
                'distanceMeters' => $shown->activity->distanceMeters,
                'route' => $shown->activity->route,
                'heights' => $shown->heights,
            ], $day->activities),
            'weather' => $longest?->weather === null ? null : self::weather($longest->weather),
            'towns' => array_map(static fn (TownReached $town): array => [
                'name' => $town->name,
                'isFirst' => $town->isFirst,
            ], $day->towns()),
            'summits' => array_map(static fn (SummitReached $summit): array => [
                'name' => $summit->name,
                'isPass' => $summit->isPass,
                'elevationMeters' => $summit->elevationMeters,
                'latitude' => $summit->position->latitude,
                'longitude' => $summit->position->longitude,
                'isFirst' => $summit->isFirst,
            ], $day->summits()),
            'photos' => array_map(
                static fn (ShownPhoto $photo): array => [
                    ...self::photo($photo, $share),
                    ...($isOneDay ? ['alongMeters' => $day->alongMeters($photo)] : []),
                ],
                $share->withPhotos ? $day->photos : [],
            ),
            'mainPhotoId' => $main === null ? null : self::nameOf($main, $share),
        ];
    }

    /** @return array<string, mixed> */
    private static function photo(ShownPhoto $shown, Share $share): array
    {
        $name = self::nameOf($shown, $share);

        return [
            'id' => $name,
            'takenAt' => self::time($shown->photo->takenAt),
            'isVideo' => $shown->photo->isVideo,
            'caption' => $shown->caption->orNull(),
            'position' => $shown->place === null ? null : [
                'latitude' => $shown->place->latitude,
                'longitude' => $shown->place->longitude,
            ],
            'width' => $shown->photo->width,
            'height' => $shown->photo->height,
            'thumbnail' => $shown->photo->thumbnail,
            'large' => $shown->photo->largeFile === null ? null : ['id' => $name],
            'hasClip' => $shown->photo->clipFile !== null,
        ];
    }

    /** @return array<string, mixed> */
    private static function weather(Weather $weather): array
    {
        return [
            'temperatureCelsius' => $weather->temperatureCelsius,
            'lowestCelsius' => $weather->lowestCelsius,
            'highestCelsius' => $weather->highestCelsius,
            'sky' => $weather->sky->value,
            'daylight' => $weather->daylight,
            'wind' => [
                'metersPerSecond' => $weather->windMetersPerSecond,
                'gustsMetersPerSecond' => $weather->gustsMetersPerSecond,
                'directionDegrees' => $weather->windDirectionDegrees,
            ],
        ];
    }

    /** The same in every copy of an address, and another one at another address. */
    private static function nameOf(ShownPhoto $shown, Share $share): string
    {
        return substr(hash('sha256', $share->address->asString() . ' ' . $shown->photo->id->asString()), 0, 32);
    }

    private static function time(DateTimeImmutable $time): string
    {
        return $time->format('c');
    }
}
