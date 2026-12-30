<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A photo or a video, as the service photos knows it. */
final readonly class Photo
{
    public function __construct(
        public HubId $id,
        public DateTimeImmutable $takenAt,
        public bool $isVideo,
        public ?Position $position,
        public ?int $width,
        public ?int $height,
        /** The id of its large picture in the hub's files; null while there is none. */
        public ?string $largeFile = null,
        /** WebP in Base64. */
        public ?string $thumbnail = null,
    ) {
    }
}
