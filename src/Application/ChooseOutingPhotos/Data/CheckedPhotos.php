<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingPhotos\Data;

use App\Domain\PickedPhotos;

final readonly class CheckedPhotos
{
    public function __construct(public string $trail, public string $activityId, public PickedPhotos $photos)
    {
    }
}
