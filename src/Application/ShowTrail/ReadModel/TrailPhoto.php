<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\ReadModel;

use App\Domain\Photo;
use App\Domain\Position;

final readonly class TrailPhoto
{
    public function __construct(
        public Photo $photo,
        /** Null when it is not known where it was taken. */
        public ?Position $place,
        /** The point of the trail nearest to it, from the trail's start; null when it was taken away from the trail. */
        public ?int $point,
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
