<?php

declare(strict_types=1);

namespace App\Application\ChooseLapPhotos\Data;

final readonly class LapPhotos
{
    /** @param list<string> $photoIds all that are shown of the lap; none: it shows no photos */
    public function __construct(public string $lake, public string $lap, public array $photoIds)
    {
    }
}
