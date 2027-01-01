<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrip\ReadModel\ShownActivity;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Activity;
use App\Domain\AdventureState;
use App\Domain\Day;
use App\Domain\EncodedLine;
use App\Domain\Photo;
use App\Domain\PublicCopy;
use App\Domain\Recording;
use App\Domain\SitePage;
use App\Domain\SiteSource;
use App\Domain\Trip;
use App\Domain\Weather;
use DateTimeImmutable;

/**
 * What visitors of the owner's site get of a trip. Every field is named here and in `SiteParts`, so nothing new reaches
 * them by itself. Never in it: ids of the hub, activities left out, photos the owner did not choose, and anything of a
 * day that was not over for 24 hours yet, or had an activity that was not. Clock times, and how far along the way a
 * photo was taken, only of a trip of one day: never of a longer one, also while only one of its days may be seen.
 */
final readonly class SiteTripCopy
{
    private const int CARD_HEIGHTS = 100;

    /** @return ?PublicCopy null while none of its days may be seen */
    public static function of(Trip $trip, SitePage $page, SiteSource $source, DateTimeImmutable $now): ?PublicCopy
    {
        $days = self::days($trip, $source, $now);
        if ($days === []) {
            return null;
        }
        $shown = new ShownTrip($trip, $days, null);
        $photos = array_merge(...array_map(static fn (ShownDay $day): array => $day->photos, $days));
        $cover = SiteParts::cover($trip->cover, $photos);
        $isOver = count($days) === count($trip->period->days);
        $state = $isOver ? AdventureState::Finished : AdventureState::Ongoing;
        $common = [
            'state' => $state->value,
            'name' => $trip->name->asString(),
            'text' => $page->withNotes ? $trip->text->orNull() : null,
            'from' => $trip->period->first()->asString(),
            'to' => $isOver ? $trip->period->last()->asString() : null,
            'distanceMeters' => $shown->distanceMeters(),
            'elevationGainMeters' => $shown->elevationGainMeters(),
        ];

        return new PublicCopy(
            [
                'kind' => 'TRIP',
                ...$common,
                'dayCount' => count($days),
                'doneMeters' => $shown->distanceMeters(),
                'cover' => $cover === null ? null : SiteParts::picture($cover->photo, $page),
                'done' => SiteParts::lines(self::routes($days)),
                'ahead' => [],
                'trail' => null,
                ...($trip->isOneDay() ? ['heights' => self::heights($days[0])] : []),
            ],
            [
                ...$common,
                ...($trip->isOneDay() ? ['timeZone' => $trip->zone->asString()] : []),
                'cover' => $cover === null ? null : SiteParts::photo($cover, $page),
                'durationSeconds' => $shown->durationSeconds(),
                'elevationLossMeters' => $shown->elevationLossMeters(),
                'newTownCount' => $shown->newTowns(),
                'newSummitCount' => $shown->newSummits(),
                'days' => array_map(
                    static fn (int $index, ShownDay $day): array
                        => self::day($index + 1, $day, $page, $trip->isOneDay()),
                    array_keys($days),
                    $days,
                ),
            ],
            SitePosition::of($state, $days[count($days) - 1]->day),
            SiteParts::pictures($photos, $page),
            $cover === null ? null : $page->pictureOf($cover->photo->id),
        );
    }

    /** @return list<ShownDay> up to the first one that may not be seen yet */
    private static function days(Trip $trip, SiteSource $source, DateTimeImmutable $now): array
    {
        $days = $seen = [];
        foreach ($trip->period->days as $day) {
            $span = $day->in($trip->zone);
            $activities = array_values(array_filter($source->activities, static fn (Activity $activity): bool
                => $span->holds($activity->startedAt)
                    && !$activity->isVirtual()
                    && !$activity->id->isIn($trip->leftOut)));
            $areOver = array_all($activities, static fn (Activity $activity): bool
                => $activity->isLongOver($trip->zone, $now));
            if (!$day->isLongOver($trip->zone, $now) || !$areOver) {
                break;
            }
            $seen = [...$seen, ...$activities];
            $days[] = self::shown($day, $activities, $seen, $trip, $source);
        }

        return $days;
    }

    /**
     * A day as the owner decided about it, with what the services said.
     *
     * @param list<Activity> $activities its own
     * @param list<Activity> $seen those and the ones of the days before: a photo after midnight may be of one of them
     */
    private static function shown(Day $day, array $activities, array $seen, Trip $trip, SiteSource $source): ShownDay
    {
        $decided = $trip->day($day);
        $heights = static fn (Activity $activity): array => $source->heights[$activity->id->asString()] ?? [];

        return new ShownDay(
            $day,
            $day->in($trip->zone),
            $decided->title,
            $decided->note,
            array_map(
                static fn (Activity $activity): ShownActivity => new ShownActivity(
                    $activity,
                    // a trip that got more days tells less of each
                    $trip->isOneDay() ? $heights($activity) : Recording::hundredOf($heights($activity)),
                ),
                $activities,
            ),
            [],
            array_map(
                static fn (Photo $photo): ShownPhoto => new ShownPhoto(
                    $photo,
                    $trip->caption($photo->id),
                    $source->placeOf($photo, $seen),
                    onWay: $source->onWay[$photo->id->asString()] ?? null,
                ),
                SiteParts::chosen($decided->photos, $source),
            ),
            0,
            true,
            $decided->mainPhoto,
        );
    }

    /** @return array<string, mixed> */
    private static function day(int $number, ShownDay $day, SitePage $page, bool $isOneDay): array
    {
        $longest = $day->longest();
        $main = $day->mainPhoto();

        return [
            'number' => $number,
            'day' => $day->day->asString(),
            'title' => $day->title(),
            'note' => $page->withNotes ? $day->note->orNull() : null,
            'sport' => $longest?->sport,
            'distanceMeters' => $day->distanceMeters(),
            'durationSeconds' => $day->durationSeconds(),
            'elevationGainMeters' => $day->elevationGainMeters(),
            'elevationLossMeters' => $day->elevationLossMeters(),
            'activities' => array_map(static fn (ShownActivity $shown): array => [
                'sport' => $shown->activity->sport,
                'name' => $shown->activity->name,
                'distanceMeters' => $shown->activity->distanceMeters,
                'durationSeconds' => $shown->activity->durationSeconds,
                'route' => $shown->activity->route,
                'heights' => $shown->heights,
                ...($isOneDay ? [
                    'startedAt' => self::minute($shown->activity->startedAt),
                    'endedAt' => $shown->activity->endedAt === null ? null : self::minute($shown->activity->endedAt),
                ] : []),
            ], $day->activities),
            'weather' => $longest?->weather === null ? null : self::weather($longest->weather),
            'towns' => array_map(SiteParts::town(...), $day->towns()),
            'summits' => array_map(SiteParts::summit(...), $day->summits()),
            'photos' => array_map(
                static fn (ShownPhoto $photo): array => [
                    ...SiteParts::photo($photo, $page),
                    ...($isOneDay ? [
                        'takenAt' => self::minute($photo->photo->takenAt),
                        'alongMeters' => $day->alongMeters($photo),
                    ] : []),
                ],
                $day->photos,
            ),
            'mainPhotoId' => $main === null ? null : $page->pictureOf($main->photo->id),
        ];
    }

    private static function minute(DateTimeImmutable $time): string
    {
        return gmdate('Y-m-d\TH:i\Z', $time->getTimestamp());
    }

    /**
     * The heights of a whole day for a card, the same distance apart, all its activities one after the other.
     *
     * @return ?list<int> null when one that went somewhere does not know its heights
     */
    private static function heights(ShownDay $day): ?array
    {
        $ways = array_values(array_filter(
            $day->activities,
            static fn (ShownActivity $shown): bool => $shown->activity->distanceMeters > 0.0,
        ));
        if ($ways === [] || array_any($ways, static fn (ShownActivity $way): bool => $way->heights === [])) {
            return null;
        }
        $heights = [];
        $start = 0.0;
        $number = 0;
        for ($i = 0; $i < self::CARD_HEIGHTS; $i++) {
            $here = $day->distanceMeters() * $i / (self::CARD_HEIGHTS - 1);
            while ($number < count($ways) - 1 && $here > $start + $ways[$number]->activity->distanceMeters) {
                $start += $ways[$number]->activity->distanceMeters;
                $number++;
            }
            $way = $ways[$number];
            // between its two nearest
            $at = min(1.0, ($here - $start) / $way->activity->distanceMeters) * (count($way->heights) - 1);
            $low = $way->heights[(int) floor($at)];
            $heights[] = (int) round($low + fmod($at, 1.0) * ($way->heights[(int) ceil($at)] - $low));
        }

        return $heights;
    }

    /**
     * Rounded: with exact values, the day and the way, anyone could look up in the archive they are from at which hours
     * the owner was out.
     *
     * @return array<string, mixed>
     */
    private static function weather(Weather $weather): array
    {
        return [
            'temperatureCelsius' => self::whole($weather->temperatureCelsius),
            'lowestCelsius' => self::whole($weather->lowestCelsius),
            'highestCelsius' => self::whole($weather->highestCelsius),
            'sky' => $weather->sky->value,
            'daylight' => $weather->daylight,
            'windMetersPerSecond' => self::whole($weather->windMetersPerSecond),
            'gustsMetersPerSecond' => self::whole($weather->gustsMetersPerSecond),
            // one of eight: 360 is north again
            'windDirectionDegrees' => (int) round($weather->windDirectionDegrees / 45) * 45 % 360,
        ];
    }

    private static function whole(float $value): float
    {
        // without the minus of -0.0
        return round($value) + 0.0;
    }

    /**
     * @param list<ShownDay> $days
     * @return list<list<array{float, float}>> of all its activities
     */
    private static function routes(array $days): array
    {
        $lines = [];
        foreach ($days as $day) {
            foreach ($day->activities as $shown) {
                $lines = [...$lines, ...array_map(EncodedLine::read(...), $shown->activity->route)];
            }
        }

        return $lines;
    }
}
