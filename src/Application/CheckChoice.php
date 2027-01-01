<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\PickedPhotos;
use App\Domain\Span;

/** The photos the owner chose for a page: each exists and was taken then. They are kept in that order. */
final readonly class CheckChoice
{
    public function __construct(private Photos $photos)
    {
    }

    /**
     * @param list<string> $photoIds
     * @param InvalidValue $outside what is wrong when one of them was not taken in the span
     */
    public function of(array $photoIds, Span $span, InvalidValue $outside): PickedPhotos|InvalidValue
    {
        $ids = [];
        foreach ($photoIds as $id) {
            $id = HubId::from($id, 'photoIds');
            if ($id instanceof InvalidValue) {
                return $id;
            }
            $ids[] = $id;
        }
        $picked = PickedPhotos::chosen($ids);
        if ($picked instanceof InvalidValue) {
            return $picked;
        }
        $photos = $picked->photos === [] ? [] : $this->photos->of($picked->photos)->answer();
        foreach ($picked->photos as $id) {
            $photo = $photos[$id->asString()] ?? null;
            if ($photo === null || !$span->holds($photo->takenAt)) {
                return $outside;
            }
        }
        usort($photos, static fn (Photo $a, Photo $b): int
            => [$a->takenAt, $a->id->asString()] <=> [$b->takenAt, $b->id->asString()]);

        return PickedPhotos::chosen(array_map(static fn (Photo $photo): HubId => $photo->id, $photos));
    }
}
