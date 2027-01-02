<?php

declare(strict_types=1);

namespace App\Application\OpenSharedSights\Data;

final readonly class SharedSightsQuery
{
    public function __construct(public string $address)
    {
    }
}
