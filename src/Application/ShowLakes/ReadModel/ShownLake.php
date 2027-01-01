<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\ReadModel;

use App\Domain\DrawnLake;
use App\Domain\Lake;
use App\Domain\Photo;
use App\Domain\SitePage;

/** A lake, as its page shows it. */
final readonly class ShownLake
{
    /**
     * @param list<ShownLap> $laps the first one first
     * @param list<ShownLap> $leftOut those the owner said were none, the first one first
     * @param ?SitePage $site as it was before the lake was read; null when it is not on the owner's site
     */
    public function __construct(
        public Lake $lake,
        public DrawnLake $drawn,
        public array $laps,
        public array $leftOut,
        public ?SitePage $site,
    ) {
    }

    /** @return list<Photo> those of its laps */
    public function photos(): array
    {
        $photos = [];
        foreach ($this->laps as $lap) {
            foreach ($lap->photos as $shown) {
                $photos[] = $shown->photo;
            }
        }

        return $photos;
    }

    /** @param array<string, string> $thumbnails by the photo's id */
    public function withThumbnails(array $thumbnails): self
    {
        return clone($this, ['laps' => array_map(
            static fn (ShownLap $lap): ShownLap => $lap->withThumbnails($thumbnails),
            $this->laps,
        )]);
    }
}
