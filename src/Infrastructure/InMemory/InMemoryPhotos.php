<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\Asked;
use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\SourceUnavailable;
use App\Domain\Span;

/** Photos a test makes up, each with its thumbnail. */
final class InMemoryPhotos implements Photos
{
    /** @var array<string, Photo> by id */
    public array $photos = [];
    /** @var list<string> the ids large pictures were asked for */
    public array $wanted = [];
    /** @var list<string> the ids clips were asked for */
    public array $wantedClips = [];
    public bool $makesPictures = true;
    public bool $isReachable = true;

    public function in(Span $span): Asked
    {
        return new Asked(fn (): array => $this->takenIn($span));
    }

    public function count(array $spans): Asked
    {
        return new Asked(fn (): array => array_map(
            fn (Span $span): int => count($this->takenIn($span)),
            $spans,
        ));
    }

    public function of(array $ids): Asked
    {
        return new Asked(function () use ($ids): array {
            $this->reachFor($ids);
            $photos = [];
            foreach ($ids as $id) {
                $photo = $this->photos[$id->asString()] ?? null;
                if ($photo !== null) {
                    $photos[$id->asString()] = $this->askedFor($photo);
                }
            }

            return $photos;
        });
    }

    public function thumbnails(array $ids): array
    {
        $this->reachFor($ids);
        $thumbnails = [];
        foreach ($ids as $id) {
            $thumbnail = ($this->photos[$id->asString()] ?? null)?->thumbnail;
            if ($thumbnail !== null) {
                $thumbnails[$id->asString()] = $thumbnail;
            }
        }

        return $thumbnails;
    }

    public function wantLarge(array $ids): void
    {
        $this->reachFor($ids);
        if (!$this->makesPictures) {
            throw new SourceUnavailable('No pictures now');
        }
        foreach ($ids as $id) {
            $this->wanted[] = $id->asString();
            if (($this->photos[$id->asString()] ?? null)?->isVideo === true) {
                $this->wantClips([$id]);
            }
        }
    }

    public function wantClips(array $ids): void
    {
        $this->reachFor($ids);
        foreach ($ids as $id) {
            $this->wantedClips[] = $id->asString();
        }
    }

    /** @return list<Photo> */
    private function takenIn(Span $span): array
    {
        $this->reach();
        $taken = array_values(array_filter(
            $this->photos,
            static fn (Photo $photo): bool => $span->holds($photo->takenAt),
        ));
        usort($taken, static fn (Photo $a, Photo $b): int => $a->takenAt <=> $b->takenAt);

        return array_map(static fn (Photo $photo): Photo => new Photo(
            $photo->id,
            $photo->takenAt,
            $photo->isVideo,
            $photo->position,
            $photo->width,
            $photo->height,
        ), $taken);
    }

    private function askedFor(Photo $photo): Photo
    {
        return new Photo(
            $photo->id,
            $photo->takenAt,
            $photo->isVideo,
            $photo->position,
            $photo->width,
            $photo->height,
            $photo->largeFile,
            clipFile: $photo->clipFile,
            needsClip: $photo->isVideo && $photo->clipFile === null
                && !in_array($photo->id->asString(), $this->wantedClips, true),
            thumbnailPath: $photo->thumbnail === null ? null : "/thumbnails/{$photo->id->asString()}.webp",
        );
    }

    /** @param list<HubId> $ids without any nothing is asked */
    private function reachFor(array $ids): void
    {
        if ($ids !== []) {
            $this->reach();
        }
    }

    private function reach(): void
    {
        if (!$this->isReachable) {
            throw new SourceUnavailable('Out of reach');
        }
    }
}
