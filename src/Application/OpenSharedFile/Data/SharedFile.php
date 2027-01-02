<?php

declare(strict_types=1);

namespace App\Application\OpenSharedFile\Data;

final readonly class SharedFile
{
    /** @param string $bytes GPX */
    public function __construct(public string $bytes)
    {
    }
}
