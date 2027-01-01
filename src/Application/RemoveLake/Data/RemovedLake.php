<?php

declare(strict_types=1);

namespace App\Application\RemoveLake\Data;

use App\Domain\Uuid;

final readonly class RemovedLake
{
    public function __construct(public Uuid $id)
    {
    }
}
