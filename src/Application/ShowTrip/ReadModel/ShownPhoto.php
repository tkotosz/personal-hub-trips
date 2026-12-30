<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\ReadModel;

use App\Domain\Photo;
use App\Domain\Position;
use App\Domain\Words;

final readonly class ShownPhoto
{
    public function __construct(
        public Photo $photo,
        public Words $caption,
        /** Null when it is not known where it was taken. */
        public ?Position $place,
    ) {
    }
}
