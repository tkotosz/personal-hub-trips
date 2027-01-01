<?php

declare(strict_types=1);

namespace App\Application\ChooseMainPhoto\Data;

final readonly class MainPhoto
{
    /** @param ?string $photoId null takes the choice back */
    public function __construct(public string $trip, public string $day, public ?string $photoId)
    {
    }
}
