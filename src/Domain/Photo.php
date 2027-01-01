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
        /** The id of the clip of a video in the hub's files; null while there is none, and for a photo. */
        public ?string $clipFile = null,
        /** Of a video: nobody has asked for its clip yet. */
        public bool $needsClip = false,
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
            $this->clipFile,
            $this->needsClip,
        );
    }

    /**
     * Where it belongs on a map: where it was taken, or, when it does not say, where the activity was then.
     *
     * @param array<Recording> $recordings by the activity's id
     */
    public function place(array $recordings): ?Position
    {
        $by = $this->placedBy($recordings);

        return $by === null ? $this->position : $recordings[$by->asString()]->at($this->takenAt);
    }

    /**
     * The activity whose recording says where it was taken; null when it says so itself, or none does.
     *
     * @param array<Recording> $recordings by the activity's id
     */
    public function placedBy(array $recordings): ?HubId
    {
        $id = $this->position !== null ? null : array_find_key(
            $recordings,
            fn (Recording $recording): bool => $recording->at($this->takenAt) !== null,
        );

        return $id === null ? null : HubId::fromTrusted((string) $id);
    }
}
