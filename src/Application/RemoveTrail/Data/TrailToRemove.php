<?php

declare(strict_types=1);

namespace App\Application\RemoveTrail\Data;

final readonly class TrailToRemove
{
    public function __construct(public string $id)
    {
    }
}
