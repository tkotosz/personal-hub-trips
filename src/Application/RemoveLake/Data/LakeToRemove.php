<?php

declare(strict_types=1);

namespace App\Application\RemoveLake\Data;

final readonly class LakeToRemove
{
    public function __construct(public string $id)
    {
    }
}
