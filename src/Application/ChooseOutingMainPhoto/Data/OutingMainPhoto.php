<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingMainPhoto\Data;

final readonly class OutingMainPhoto
{
    /** @param ?string $photoId null takes the choice back */
    public function __construct(public string $trail, public string $activityId, public ?string $photoId)
    {
    }
}
