<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\ReadModel;

use App\Application\ShowTrail\Data\OnTrail;
use App\Domain\Activity;
use App\Domain\Day;
use App\Domain\Photo;
use App\Domain\Plan\PlannedTrip;
use App\Domain\SitePage;
use App\Domain\Trail;
use App\Domain\TrailLine;
use App\Domain\TrailProgress;
use App\Domain\TrailSource;

/** A trail, as its page shows it. */
final readonly class ShownTrail
{
    /**
     * @param list<ShownOuting> $outings the first one first
     * @param list<OnTrail> $asked activities that may be part of it: the owner has not said yet
     * @param list<Activity> $declined those the owner said no to
     * @param ?SitePage $site as it was before the trail was read; null when it is not on the owner's site
     * @param ?TrailSource $siteSource who made it, as last named for the site; null when never named
     * @param list<PlannedTrip> $planned the outings that are planned on it and not over yet, the next one first
     */
    public function __construct(
        public Trail $trail,
        public TrailLine $line,
        public TrailProgress $progress,
        public array $outings,
        public array $asked,
        public array $declined,
        public ?Photo $cover,
        public ?SitePage $site = null,
        public ?TrailSource $siteSource = null,
        public array $planned = [],
    ) {
    }

    /** @return list<Photo> those of its outings, and the cover once more */
    public function photos(): array
    {
        $photos = $this->cover === null ? [] : [$this->cover];
        foreach ($this->outings as $outing) {
            foreach ($outing->photos as $shown) {
                $photos[] = $shown->photo;
            }
        }

        return $photos;
    }

    /** @param array<string, string> $thumbnails by the photo's id */
    public function withThumbnails(array $thumbnails): self
    {
        return clone($this, [
            'outings' => array_map(
                static fn (ShownOuting $outing): ShownOuting => $outing->withThumbnails($thumbnails),
                $this->outings,
            ),
            'cover' => $this->cover?->withThumbnail($thumbnails[$this->cover->id->asString()] ?? null),
        ]);
    }

    /** The day a stamping point was first reached; null while it is still ahead. */
    public function stampedOn(int $stamp): ?Day
    {
        return array_find(
            $this->outings,
            static fn (ShownOuting $outing): bool => in_array($stamp, $outing->passage->stamps, true),
        )?->day;
    }
}
