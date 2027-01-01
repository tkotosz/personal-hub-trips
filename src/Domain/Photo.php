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
        /** WebP in Base64. Only on one that is copied for others (`ReadThumbnails`): a page does without. */
        public ?string $thumbnail = null,
        /** The id of the clip of a video in the hub's files; null while there is none, and for a photo. */
        public ?string $clipFile = null,
        /** Of a video: nobody has asked for its clip yet. */
        public bool $needsClip = false,
        /** Where the owner's browser gets its small picture, on the admin host; null when there is none. */
        public ?string $thumbnailPath = null,
    ) {
    }

    public function placedAt(?Position $place): self
    {
        return clone($this, ['position' => $place]);
    }

    public function withThumbnail(?string $thumbnail): self
    {
        return clone($this, ['thumbnail' => $thumbnail]);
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

    /**
     * Where along the way of an activity it was taken. Of two that know it, the one it was taken during: a walk begins
     * where the ride before it ended.
     *
     * @param array<Recording> $recordings by the activity's id
     */
    public function onWay(array $recordings): ?OnWay
    {
        $nearest = null;
        $least = PHP_INT_MAX;
        foreach ($recordings as $id => $recording) {
            $share = $recording->shareAt($this->takenAt, $this->position);
            $seconds = $recording->secondsFrom($this->takenAt);
            if ($share !== null && $seconds < $least) {
                $least = $seconds;
                $nearest = new OnWay(HubId::fromTrusted((string) $id), $share);
            }
        }

        return $nearest;
    }
}
