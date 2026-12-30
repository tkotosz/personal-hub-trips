<?php

declare(strict_types=1);

namespace App\Application\OpenSharedPicture\Data;

final readonly class SharedPicture
{
    /** @param string $bytes WebP */
    public function __construct(public string $bytes)
    {
    }
}
