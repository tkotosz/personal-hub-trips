<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\ReadModel;

use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Domain\DrawnLap;

/** A lap, as the page of its lake shows it. */
final readonly class ShownLap
{
    /**
     * @param list<ShownPhoto> $photos those the owner chose, in the order they were taken; none when nobody asked
     * @param ?int $photoCount all that can be chosen for it; null when nobody asked
     */
    public function __construct(public DrawnLap $drawn, public array $photos, public ?int $photoCount)
    {
    }

    /** @param array<string, string> $thumbnails by the photo's id */
    public function withThumbnails(array $thumbnails): self
    {
        return clone($this, ['photos' => array_map(
            static fn (ShownPhoto $photo): ShownPhoto => $photo->withThumbnail($thumbnails),
            $this->photos,
        )]);
    }
}
