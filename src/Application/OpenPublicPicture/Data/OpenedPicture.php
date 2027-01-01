<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture\Data;

final readonly class OpenedPicture
{
    public function __construct(public string $bytes, public string $type = 'image/webp')
    {
    }
}
