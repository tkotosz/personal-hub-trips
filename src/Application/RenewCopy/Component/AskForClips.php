<?php

declare(strict_types=1);

namespace App\Application\RenewCopy\Component;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\HubId;
use App\Domain\Photos;

/**
 * The clips of the videos others see that nobody has asked for: a video may have been chosen before there were clips.
 * The service photos keeps what was asked for, so each is asked for once, also one that no clip could be made of.
 */
final readonly class AskForClips
{
    public function __construct(private Photos $photos)
    {
    }

    public function __invoke(ShownTrip|ShownTrail|ShownLake $shown): void
    {
        /** @var list<HubId> $ids */
        $ids = [];
        $parts = match (true) {
            $shown instanceof ShownTrip => $shown->days,
            $shown instanceof ShownTrail => $shown->outings,
            $shown instanceof ShownLake => $shown->laps,
        };
        foreach ($parts as $part) {
            foreach ($part->photos as $photo) {
                if ($photo->photo->needsClip) {
                    $ids[] = $photo->photo->id;
                }
            }
        }
        $this->photos->wantClips($ids);
    }
}
