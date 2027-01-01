<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingPhotos\Data;

use App\Domain\PickedPhotos;

final readonly class CheckedPhotos
{
    /** @param bool $areNew false when some were only taken away */
    public function __construct(
        public string $trail,
        public string $activityId,
        public PickedPhotos $photos,
        public bool $areNew = true,
    ) {
    }
}
