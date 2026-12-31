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

    public function placedAt(?Position $place): self
    {
        return new self(
            $this->id,
            $this->takenAt,
            $this->isVideo,
            $place,
            $this->width,
            $this->height,
            $this->largeFile,
            $this->thumbnail,
        );
    }

    /**
     * Where it belongs on a map: where it was taken, or, when it does not say, where the activity was then.
     *
     * @param array<Recording> $recordings
     */
    public function place(array $recordings): ?Position
    {
        if ($this->position !== null) {
            return $this->position;
        }
        foreach ($recordings as $recording) {
            $place = $recording->at($this->takenAt);
            if ($place !== null) {
                return $place;
            }
        }

        return null;
    }
}
