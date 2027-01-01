<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture\Data;

final readonly class PublicPictureQuery
{
    /** @param string $size small, large or preview; there is no other one */
    public function __construct(public string $name, public string $size)
    {
    }
}
