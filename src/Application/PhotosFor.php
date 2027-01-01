<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Photos;
use App\Domain\PhotoSuggestion;
use App\Domain\PickedPhotos;
use App\Domain\Span;

/** The hub's suggestions of photos for a page, their large pictures asked for. */
final readonly class PhotosFor
{
    public function __construct(private Photos $photos)
    {
    }

    /**
     * @template K of array-key
     * @param array<K, array{Span, int}> $spans each with how many photos were taken then
     * @return array<K, PickedPhotos>
     */
    public function spans(array $spans): array
    {
        $taken = array_map(fn (array $span) => $span[1] === 0 ? null : $this->photos->in($span[0]), $spans);
        $picked = [];
        foreach ($spans as $key => [, $count]) {
            $photos = $taken[$key]?->answer() ?? [];
            $picked[$key] = PickedPhotos::suggested(PhotoSuggestion::from($photos), $count);
        }
        $ids = array_merge(...array_map(
            static fn (PickedPhotos $suggestion): array => $suggestion->photos,
            array_values($picked),
        ));
        if ($ids !== []) {
            $this->photos->wantLarge($ids);
        }

        return $picked;
    }
}
