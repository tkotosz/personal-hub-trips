<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\HubId;
use App\Domain\OnWay;
use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\Words;

final readonly class ShownPhoto
{
    public function __construct(
        public Photo $photo,
        public Words $caption,
        /** Null when it is not known where it was taken. */
        public ?Position $place,
        /** The activity whose recording says where; null when the photo says so itself. */
        public ?HubId $placedBy = null,
        /** Where along the way it was taken, on a trip of one day; null where nobody knows, and everywhere else. */
        public ?OnWay $onWay = null,
    ) {
    }

    /** @param array<string, string> $thumbnails by the photo's id */
    public function withThumbnail(array $thumbnails): self
    {
        return clone($this, [
            'photo' => $this->photo->withThumbnail($thumbnails[$this->photo->id->asString()] ?? null),
        ]);
    }
}
