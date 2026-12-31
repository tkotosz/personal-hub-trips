<?php

declare(strict_types=1);

namespace App\Application\DrawTrail\Data;

final readonly class TrailToDraw
{
    /** @param string $fileId the file with its new line, in the hub's files */
    public function __construct(public string $trail, public string $fileId)
    {
    }
}
