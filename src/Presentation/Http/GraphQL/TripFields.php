<?php

declare(strict_types=1);

namespace App\Presentation\Http\GraphQL;

use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Activity;
use App\Domain\Photo;
use App\Domain\Share;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\Weather;
use DateTimeImmutable;
use DateTimeZone;

/** A trip's page as the schema's type `Trip`. */
final readonly class TripFields
{
    /** @param string $shareBaseUrl where guests open a shared trip, without the slash at its end */
    public function __construct(private string $shareBaseUrl)
    {
    }

    /** @return array<string, mixed> */
    public function trip(ShownTrip $shown): array
    {
        $trip = $shown->trip;

        return [
            'id' => $trip->id->asString(),
            'name' => $trip->name->asString(),
            'from' => $trip->period->first()->asString(),
            'to' => $trip->period->last()->asString(),
            'timeZone' => $trip->zone->asString(),
            'text' => $trip->text->orNull(),
            'cover' => $shown->cover === null ? null : self::photo($shown->cover),
            'days' => array_map(self::day(...), array_keys($shown->days), $shown->days),
            'distanceMeters' => $shown->distanceMeters(),
            'durationSeconds' => $shown->durationSeconds(),
            'elevationGainMeters' => $shown->elevationGainMeters(),
            'elevationLossMeters' => $shown->elevationLossMeters(),
            'newTownCount' => $shown->newTowns(),
            'newSummitCount' => $shown->newSummits(),
            'share' => $shown->share === null ? null : $this->share($shown->share),
        ];
    }

    /** @return array<string, mixed> */
    private function share(Share $share): array
    {
        return [
            'url' => "$this->shareBaseUrl/trip/{$share->address->asString()}",
            'withPhotos' => $share->withPhotos,
            'withNotes' => $share->withNotes,
            'sharedAt' => self::time($share->sharedAt),
        ];
    }

    /** @return array{id: string, thumbnailPath: ?string, large: ?array{id: string}} */
    public static function pictures(Photo $photo): array
    {
        return [
            'id' => $photo->id->asString(),
            'thumbnailPath' => $photo->thumbnailPath,
            'large' => $photo->largeFile === null ? null : ['id' => $photo->largeFile],
        ];
    }

    /** @return array<string, mixed> */
    private static function day(int $index, ShownDay $day): array
    {
        $longest = $day->longest();

        return [
            'number' => $index + 1,
            'day' => $day->day->asString(),
            'startsAt' => self::time($day->span->from),
            'endsAt' => self::time($day->span->to),
            'title' => $day->title(),
            'ownTitle' => $day->ownTitle->orNull(),
            'note' => $day->note->orNull(),
            'activities' => array_map(self::activity(...), $day->activities),
            'leftOut' => array_map(self::leftOut(...), $day->leftOut),
            'sport' => $longest?->sport,
            'distanceMeters' => $day->distanceMeters(),
            'durationSeconds' => $day->durationSeconds(),
            'elevationGainMeters' => $day->elevationGainMeters(),
            'elevationLossMeters' => $day->elevationLossMeters(),
            'weather' => $longest?->weather === null ? null : self::weather($longest->weather),
            'towns' => array_map(self::town(...), $day->towns()),
            'summits' => array_map(self::summit(...), $day->summits()),
            'photos' => array_map(static fn (ShownPhoto $photo): array => [
                ...self::photo($photo),
                'alongMeters' => $day->alongMeters($photo),
            ], $day->photos),
            'photoCount' => $day->photoCount,
            'arePhotosChosen' => $day->arePhotosChosen,
            'mainPhotoId' => $day->mainPhoto()?->photo->id->asString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function leftOut(Activity $activity): array
    {
        return [
            'id' => $activity->id->asString(),
            'sport' => $activity->sport,
            'name' => $activity->name,
            'startedAt' => self::time($activity->startedAt),
            'distanceMeters' => $activity->distanceMeters,
        ];
    }

    /** @return array<string, mixed> */
    public static function town(TownReached $town): array
    {
        return ['name' => $town->name, 'country' => $town->country, 'isFirst' => $town->isFirst];
    }

    /** @return array<string, mixed> */
    public static function summit(SummitReached $summit): array
    {
        return [
            'name' => $summit->name,
            'isPass' => $summit->isPass,
            'elevationMeters' => $summit->elevationMeters,
            'latitude' => $summit->position->latitude,
            'longitude' => $summit->position->longitude,
            'isFirst' => $summit->isFirst,
        ];
    }

    /** @return array<string, mixed> */
    public static function activity(ShownActivity $shown): array
    {
        $activity = $shown->activity;

        return [
            'id' => $activity->id->asString(),
            'sport' => $activity->sport,
            'name' => $activity->name,
            'startedAt' => self::time($activity->startedAt),
            'endedAt' => $activity->endedAt === null ? null : self::time($activity->endedAt),
            'durationSeconds' => $activity->durationSeconds,
            'distanceMeters' => $activity->distanceMeters,
            'elevationGainMeters' => $activity->elevationGainMeters,
            'elevationLossMeters' => $shown->elevationLossMeters(),
            'route' => $activity->route,
            'heights' => $shown->heights,
        ];
    }

    /** @return array<string, mixed> */
    public static function photo(ShownPhoto $shown): array
    {
        return [
            'takenAt' => self::time($shown->photo->takenAt),
            'isVideo' => $shown->photo->isVideo,
            'caption' => $shown->caption->orNull(),
            'position' => $shown->place === null ? null : [
                'latitude' => $shown->place->latitude,
                'longitude' => $shown->place->longitude,
            ],
            'width' => $shown->photo->width,
            'height' => $shown->photo->height,
            'clip' => $shown->photo->clipFile === null ? null : ['id' => $shown->photo->clipFile],
            ...self::pictures($shown->photo),
        ];
    }

    /** @return array<string, mixed> */
    private static function weather(Weather $weather): array
    {
        return [
            'temperatureCelsius' => $weather->temperatureCelsius,
            'lowestCelsius' => $weather->lowestCelsius,
            'highestCelsius' => $weather->highestCelsius,
            'feelsLikeCelsius' => $weather->feelsLikeCelsius,
            'sky' => $weather->sky->value,
            'daylight' => $weather->daylight,
            'wind' => [
                'metersPerSecond' => $weather->windMetersPerSecond,
                'gustsMetersPerSecond' => $weather->gustsMetersPerSecond,
                'directionDegrees' => $weather->windDirectionDegrees,
            ],
        ];
    }

    public static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.v\Z');
    }
}
