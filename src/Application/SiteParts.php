<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\EncodedLine;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\PickedPhotos;
use App\Domain\SimplerLine;
use App\Domain\SitePage;
use App\Domain\SiteSource;
use App\Domain\SummitReached;
use App\Domain\TownReached;

/** What the copies of a trip and of a trail for the owner's site have in common, every field named here. */
final readonly class SiteParts
{
    /** How far a line on a card may be from the real one: it is drawn on a map of a whole country. */
    private const float CARD_LINE_METERS = 60.0;

    /**
     * Those the owner chose: what the hub suggests is not on the site.
     *
     * @return list<Photo> in the order they were taken
     */
    public static function chosen(?PickedPhotos $picked, SiteSource $source): array
    {
        return $picked?->isChosen() !== true ? [] : array_values(array_filter(array_map(
            static fn (HubId $id): ?Photo => $source->photos[$id->asString()] ?? null,
            $picked->photos,
        )));
    }

    /**
     * The one the owner chose while it is shown, else one from the middle.
     *
     * @param list<ShownPhoto> $photos
     */
    public static function cover(?HubId $chosen, array $photos): ?ShownPhoto
    {
        return array_find(
            $photos,
            static fn (ShownPhoto $photo): bool => $chosen?->equals($photo->photo->id) === true,
        ) ?? $photos[intdiv(count($photos), 2)] ?? null;
    }

    /**
     * @param list<ShownPhoto> $photos
     * @return array<string, Photo> by the names visitors know them by
     */
    public static function pictures(array $photos, SitePage $page): array
    {
        $pictures = [];
        foreach ($photos as $photo) {
            $pictures[$page->pictureOf($photo->photo->id)] = $photo->photo;
        }

        return $pictures;
    }

    /** @return array<string, mixed> */
    public static function photo(ShownPhoto $shown, SitePage $page): array
    {
        return [
            'id' => $page->pictureOf($shown->photo->id),
            'isVideo' => $shown->photo->isVideo,
            'hasClip' => $shown->photo->clipFile !== null,
            'caption' => $shown->caption->orNull(),
            'position' => $shown->place === null ? null : [
                'latitude' => $shown->place->latitude,
                'longitude' => $shown->place->longitude,
            ],
            'picture' => self::picture($shown->photo, $page),
        ];
    }

    /**
     * Its addresses are made when it is read (`PublicSubgraph`).
     *
     * @return array{name: string, hasLarge: bool, width: ?int, height: ?int}
     */
    public static function picture(Photo $photo, SitePage $page): array
    {
        return [
            'name' => $page->pictureOf($photo->id),
            'hasLarge' => $photo->largeFile !== null,
            'width' => $photo->width,
            'height' => $photo->height,
        ];
    }

    /** @return array<string, mixed> */
    public static function town(TownReached $town): array
    {
        return ['name' => $town->name, 'isFirst' => $town->isFirst];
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

    /**
     * Lines for a card, simplified.
     *
     * @param list<list<array{float, float}>> $lines
     * @return list<string> without those of a single point
     */
    public static function lines(array $lines): array
    {
        return array_map(
            static fn (array $line): string => EncodedLine::of(SimplerLine::of($line, self::CARD_LINE_METERS)),
            array_values(array_filter($lines, static fn (array $line): bool => count($line) > 1)),
        );
    }
}
