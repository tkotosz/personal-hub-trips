<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingPhotos\Data;

final readonly class OutingPhotos
{
    /** @param list<string> $photoIds all that are shown of the outing; none: it shows no photos */
    public function __construct(public string $trail, public string $activityId, public array $photoIds)
    {
    }
}
