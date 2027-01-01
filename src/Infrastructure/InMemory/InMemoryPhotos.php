<?php

declare(strict_types=1);

namespace App\Infrastructure\InMemory;

use App\Domain\HubId;
use App\Domain\Photo;
use App\Domain\Photos;
use App\Domain\SourceUnavailable;
use App\Domain\Span;

/** Photos a test makes up. */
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

    public function in(Span $span): array
    {
        $this->reach();
        $taken = array_values(array_filter(
            $this->photos,
            static fn (Photo $photo): bool => $span->holds($photo->takenAt),
        ));
        usort($taken, static fn (Photo $a, Photo $b): int => $a->takenAt <=> $b->takenAt);

        return $taken;
    }

    public function count(array $spans): array
    {
        return array_map(fn (Span $span): int => count($this->in($span)), $spans);
    }

    public function of(array $ids): array
    {
        $this->reach();
        $photos = [];
        foreach ($ids as $id) {
            $photo = $this->photos[$id->asString()] ?? null;
            if ($photo !== null) {
                $photos[$id->asString()] = $photo;
            }
        }

        return $photos;
    }

    public function wantLarge(array $ids): void
    {
        $this->reach();
        if (!$this->makesPictures) {
            throw new SourceUnavailable('No pictures now');
        }
        foreach ($ids as $id) {
            $this->wanted[] = $id->asString();
            if (($this->photos[$id->asString()] ?? null)?->isVideo === true) {
                $this->wantedClips[] = $id->asString();
            }
        }
    }

    private function reach(): void
    {
        if (!$this->isReachable) {
            throw new SourceUnavailable('Out of reach');
        }
    }
}
