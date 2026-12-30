<?php

declare(strict_types=1);

namespace App\Application\OpenSharedTrip\Data;

final readonly class SharedContent
{
    public function __construct(public string $json)
    {
    }
}
