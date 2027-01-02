<?php

declare(strict_types=1);

namespace App\Application\OpenSharedSights\Data;

final readonly class SharedSights
{
    public function __construct(public string $json)
    {
    }
}
