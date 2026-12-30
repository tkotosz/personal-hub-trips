<?php

declare(strict_types=1);

namespace App\Application\ChoosePhotos\Data;

final readonly class PhotosToShow
{
    /** @param list<string> $photoIds all that are shown on the day; none: it shows no photos */
    public function __construct(public string $trip, public string $day, public array $photoIds)
    {
    }
}
