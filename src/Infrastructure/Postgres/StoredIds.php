<?php

declare(strict_types=1);

namespace App\Infrastructure\Postgres;

use App\Domain\HubId;
use App\Domain\PickedPhotos;
use RuntimeException;

use function Safe\json_encode;

/** Ids of activities or photos in one column, a JSON array. */
final readonly class StoredIds
{
    /** Picked photos, in the columns `photos` and `suggested_from`. */
    public static function photos(Row $row): ?PickedPhotos
    {
        if ($row->textOrNull('photos') === null) {
            return null;
        }
        $ids = array_map(HubId::fromTrusted(...), $row->texts('photos'));
        $from = $row->numberOrNull('suggested_from');
        $photos = $from === null ? PickedPhotos::chosen($ids) : PickedPhotos::suggested($ids, $from);

        return $photos instanceof PickedPhotos
            ? $photos
            : throw new RuntimeException('The stored photos are too many');
    }

    /** The large one of them, in the column `main_photo`. */
    public static function mainPhoto(Row $row): ?HubId
    {
        $photo = $row->textOrNull('main_photo');

        return $photo === null ? null : HubId::fromTrusted($photo);
    }

    /** @param list<HubId> $ids */
    public static function write(array $ids): string
    {
        return json_encode(array_map(static fn (HubId $id): string => $id->asString(), $ids));
    }
}
