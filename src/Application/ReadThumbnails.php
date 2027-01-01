<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Photo;
use App\Domain\Photos;

/**
 * The page with the thumbnails themselves, for a copy others get: they can't ask the service photos for one. The
 * owner's page does without, as reading hundreds of them takes seconds.
 */
final readonly class ReadThumbnails
{
    public function __construct(private Photos $photos)
    {
    }

    public function __invoke(ShownTrip|ShownTrail|ShownLake $shown): ShownTrip|ShownTrail|ShownLake
    {
        return $shown->withThumbnails($this->photos->thumbnails(array_values(array_map(
            static fn (Photo $photo) => $photo->id,
            array_filter($shown->photos(), static fn (Photo $photo): bool => $photo->thumbnailPath !== null),
        ))));
    }
}
