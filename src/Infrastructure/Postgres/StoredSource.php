<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\Activity;
use App\Domain\HubId;
use App\Domain\OnWay;
use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\SiteSource;
use App\Domain\Sky;
use App\Domain\SummitReached;
use App\Domain\TownReached;
use App\Domain\Weather;
use App\Infrastructure\Json;
use DateTimeImmutable;
use RuntimeException;

use function Safe\json_decode;
use function Safe\json_encode;

/** What the services said about activities and photos, as JSON (migrations/004-site.sql). No pictures. */
final readonly class StoredSource
{
    public static function write(SiteSource $source): string
    {
        return json_encode([
            'activities' => array_map(static fn (Activity $activity): array => [
                'id' => $activity->id->asString(),
                'sport' => $activity->sport,
                'name' => $activity->name,
                'startedAt' => $activity->startedAt->format('c'),
                'endedAt' => $activity->endedAt?->format('c'),
                'isOffSite' => $activity->isOffSite,
                'durationSeconds' => $activity->durationSeconds,
                'distanceMeters' => $activity->distanceMeters,
                'elevationGainMeters' => $activity->elevationGainMeters,
                'route' => $activity->route,
                'heights' => $source->heights[$activity->id->asString()] ?? [],
                'weather' => $activity->weather === null ? null : get_object_vars($activity->weather),
                'towns' => array_map(get_object_vars(...), $activity->towns),
                'summits' => array_map(static fn (SummitReached $summit): array => [
                    ...get_object_vars($summit),
                    'position' => get_object_vars($summit->position),
                ], $activity->summits),
            ], $source->activities),
            'photos' => array_map(static fn (Photo $photo): array => [
                'id' => $photo->id->asString(),
                'takenAt' => $photo->takenAt->format('c'),
                'isVideo' => $photo->isVideo,
                'position' => $photo->position === null ? null : get_object_vars($photo->position),
                'placedBy' => ($source->placedBy[$photo->id->asString()] ?? null)?->asString(),
                'onWay' => self::onWay($source->onWay[$photo->id->asString()] ?? null),
                'width' => $photo->width,
                'height' => $photo->height,
                'file' => $photo->largeFile,
                'clip' => $photo->clipFile,
            ], array_values($source->photos)),
        ]);
    }

    public static function read(string $json): SiteSource
    {
        $source = Json::object(json_decode($json, true));
        $activities = $heights = $photos = $placedBy = $onWay = [];
        foreach ($source->list('activities') as $activity) {
            $activities[] = self::activity($activity);
            $heights[$activity->text('id')] = self::heights($activity);
        }
        foreach ($source->list('photos') as $photo) {
            $photos[$photo->text('id')] = self::photo($photo);
            if ($photo->has('placedBy')) {
                $placedBy[$photo->text('id')] = HubId::fromTrusted($photo->text('placedBy'));
            }
            if ($photo->has('onWay')) {
                $onWay[$photo->text('id')] = new OnWay(
                    HubId::fromTrusted($photo->in('onWay')->text('activity')),
                    $photo->in('onWay')->number('share'),
                );
            }
        }

        return new SiteSource($activities, $heights, $photos, $placedBy, $onWay);
    }

    /** @return ?array{activity: string, share: float} */
    private static function onWay(?OnWay $onWay): ?array
    {
        return $onWay === null ? null : ['activity' => $onWay->activity->asString(), 'share' => $onWay->share];
    }

    private static function activity(Json $activity): Activity
    {
        return new Activity(
            HubId::fromTrusted($activity->text('id')),
            $activity->text('sport'),
            $activity->text('name'),
            self::time($activity->text('startedAt')),
            (int) $activity->number('durationSeconds'),
            $activity->number('distanceMeters'),
            $activity->has('elevationGainMeters') ? $activity->number('elevationGainMeters') : null,
            $activity->texts('route'),
            $activity->has('weather') ? self::weather($activity->in('weather')) : null,
            array_map(static fn (Json $town): TownReached => new TownReached(
                $town->text('id'),
                $town->text('name'),
                $town->text('country'),
                $town->isTrue('isFirst'),
            ), $activity->list('towns')),
            array_map(static fn (Json $summit): SummitReached => new SummitReached(
                $summit->text('id'),
                $summit->text('name'),
                $summit->isTrue('isPass'),
                $summit->has('elevationMeters') ? (int) $summit->number('elevationMeters') : null,
                self::position($summit->in('position')),
                $summit->isTrue('isFirst'),
            ), $activity->list('summits')),
            $activity->has('endedAt') ? self::time($activity->text('endedAt')) : null,
            // one an older release kept does not say it
            $activity->isTrue('isOffSite'),
        );
    }

    private static function weather(Json $weather): Weather
    {
        return new Weather(
            $weather->number('temperatureCelsius'),
            $weather->number('lowestCelsius'),
            $weather->number('highestCelsius'),
            $weather->number('feelsLikeCelsius'),
            Sky::from($weather->text('sky')),
            $weather->isTrue('daylight'),
            $weather->number('windMetersPerSecond'),
            $weather->number('gustsMetersPerSecond'),
            (int) $weather->number('windDirectionDegrees'),
        );
    }

    private static function photo(Json $photo): Photo
    {
        return new Photo(
            HubId::fromTrusted($photo->text('id')),
            self::time($photo->text('takenAt')),
            $photo->isTrue('isVideo'),
            $photo->has('position') ? self::position($photo->in('position')) : null,
            $photo->has('width') ? (int) $photo->number('width') : null,
            $photo->has('height') ? (int) $photo->number('height') : null,
            $photo->has('file') ? $photo->text('file') : null,
            clipFile: $photo->has('clip') ? $photo->text('clip') : null,
        );
    }

    /** @return list<int> */
    private static function heights(Json $activity): array
    {
        return array_map(
            static fn (float $meters): int => (int) $meters,
            $activity->numbers('heights'),
        );
    }

    private static function position(Json $position): Position
    {
        return Position::fromTrusted($position->number('latitude'), $position->number('longitude'));
    }

    private static function time(string $time): DateTimeImmutable
    {
        $read = DateTimeImmutable::createFromFormat(DATE_ATOM, $time);

        return $read === false ? throw new RuntimeException('A stored time is not one') : $read;
    }
}
