<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\ReadModel;

use App\Domain\Photo;
use App\Domain\Position;

final readonly class TrailPhoto
{
    public function __construct(
        public Photo $photo,
        /** Null when it is not known where it was taken. */
        public ?Position $place,
        /** The point of the trail nearest to it, from the trail's start; null when it was taken away from the trail. */
        public ?int $point,
    ) {
    }
}
