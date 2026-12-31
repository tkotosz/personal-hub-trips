<?php

declare(strict_types=1);

namespace App\Application\ChoosePhotos\Data;

use App\Domain\Day;
use App\Domain\PickedPhotos;
use App\Domain\Trip;

final readonly class CheckedPhotos
{
    /** @param bool $areNew false when some were only taken away */
    public function __construct(
        public Trip $trip,
        public Day $day,
        public PickedPhotos $photos,
        public bool $areNew = true,
    ) {
    }
}
