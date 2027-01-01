<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture\Data;

final readonly class OpenedPicture
{
    /** @param string $bytes WebP */
    public function __construct(public string $bytes)
    {
    }
}
