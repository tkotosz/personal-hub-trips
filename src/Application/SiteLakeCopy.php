<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\AdventureKind;
use App\Domain\DrawnLap;
use App\Domain\Lake;
use App\Domain\LapFinder;
use App\Domain\Photo;
use App\Domain\PublicCopy;
use App\Domain\SitePage;
use App\Domain\SiteSource;
use App\Domain\Words;
use DateTimeImmutable;

/**
 * What visitors of the owner's site get of a lake: its card and its page are one. Every field is named here and in
 * `SiteLakeParts` and `SiteParts`, so nothing new reaches them by itself. Never in it: ids of the hub, clock times, a
 * lap with a ride that was not over for 24 hours or is kept off the site, what the owner said was none, whether a lap
 * was added by hand, photos they did not choose, and the place to visit.
 */
final readonly class SiteLakeCopy
{
    /** Null without a lap to show, and for a lake without a page of its own. */
    public static function of(
        Lake $lake,
        SitePage $page,
        SiteSource $source,
        LapFinder $finder,
        DateTimeImmutable $now,
    ): ?PublicCopy {
        $drawn = SiteLakeParts::seen($lake, $source, $finder, $now);
        if (!$lake->hasPage || $drawn->laps === []) {
            return null;
        }
        $photosOf = static fn (DrawnLap $lap): array => array_map(
            static fn (Photo $photo): ShownPhoto
                => new ShownPhoto($photo, Words::none(), $source->placeOf($photo, $lap->found->rides)),
            SiteParts::chosen($lap->lap->photos, $source),
        );
        $photos = array_merge(...array_map($photosOf, $drawn->laps));
        $cover = SiteParts::cover(null, $photos);

        return new PublicCopy(
            null,
            [
                'kind' => AdventureKind::Lake->value,
                'name' => self::nameOf($lake),
                'text' => $lake->text->orNull(),
                ...SiteLakeParts::drawing($lake, $drawn),
                'cover' => $cover === null ? null : SiteParts::photo($cover, $page),
                'laps' => array_map(
                    static fn (DrawnLap $lap): array => self::lap($lap, $photosOf($lap), $page),
                    $drawn->laps,
                ),
            ],
            null,
            SiteParts::pictures($photos, $page),
            $cover === null ? null : $page->pictureOf($cover->photo->id),
        );
    }

    /** What its page is called; its address is made from it. */
    public static function nameOf(Lake $lake): string
    {
        return "Around {$lake->name->asString()}";
    }

    /**
     * @param list<ShownPhoto> $photos
     * @return array<string, mixed>
     */
    private static function lap(DrawnLap $lap, array $photos, SitePage $page): array
    {
        return [
            'name' => $lap->name(),
            'from' => $lap->from()->asString(),
            'to' => $lap->to()->asString(),
            'dayCount' => count($lap->days),
            'distanceMeters' => $lap->found->distanceMeters,
            'durationSeconds' => $lap->found->durationSeconds,
            'elevationGainMeters' => $lap->found->elevationGainMeters,
            'rideMeters' => $lap->found->rideMeters(),
            'isFastest' => $lap->isFastest,
            'notFastestBecause' => $lap->lap->notFastest->orNull(),
            'route' => $lap->found->route,
            'photos' => array_map(
                static fn (ShownPhoto $photo): array => SiteParts::photo($photo, $page),
                $photos,
            ),
        ];
    }
}
