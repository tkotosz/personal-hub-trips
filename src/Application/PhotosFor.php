<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\Photos;
use App\Domain\PhotoSuggestion;
use App\Domain\PickedPhotos;
use App\Domain\Span;

/** The hub's suggestion of photos for a page, their large pictures asked for. */
final readonly class PhotosFor
{
    public function __construct(private Photos $photos)
    {
    }

    /** @param int $count how many were taken then */
    public function span(Span $span, int $count): PickedPhotos
    {
        $ids = $count === 0 ? [] : PhotoSuggestion::from($this->photos->in($span));
        if ($ids !== []) {
            $this->photos->wantLarge($ids);
        }

        return PickedPhotos::suggested($ids, $count);
    }
}
