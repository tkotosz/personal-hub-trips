<?php

declare(strict_types=1);

namespace App\Application\RemoveTrip\Data;

use App\Domain\Uuid;

final readonly class RemovedTrip
{
    public function __construct(public Uuid $id)
    {
    }
}
