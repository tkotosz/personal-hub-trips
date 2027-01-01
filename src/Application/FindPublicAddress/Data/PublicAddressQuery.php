<?php

declare(strict_types=1);

namespace App\Application\FindPublicAddress\Data;

final readonly class PublicAddressQuery
{
    public function __construct(public string $slug)
    {
    }
}
