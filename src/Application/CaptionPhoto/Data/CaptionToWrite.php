<?php

declare(strict_types=1);

namespace App\Application\CaptionPhoto\Data;

final readonly class CaptionToWrite
{
    /** @param string $caption an empty one takes it away */
    public function __construct(public string $trip, public string $photoId, public string $caption)
    {
    }
}
