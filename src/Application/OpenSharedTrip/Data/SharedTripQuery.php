<?php

declare(strict_types=1);

namespace App\Application\OpenSharedTrip\Data;

final readonly class SharedTripQuery
{
    public function __construct(public string $address)
    {
    }
}
