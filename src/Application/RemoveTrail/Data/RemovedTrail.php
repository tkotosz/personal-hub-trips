<?php

declare(strict_types=1);

namespace App\Application\RemoveTrail\Data;

use App\Domain\Uuid;

final readonly class RemovedTrail
{
    public function __construct(public Uuid $id)
    {
    }
}
