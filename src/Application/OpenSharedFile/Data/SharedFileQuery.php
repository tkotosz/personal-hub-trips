<?php

declare(strict_types=1);

namespace App\Application\OpenSharedFile\Data;

final readonly class SharedFileQuery
{
    public function __construct(public string $address, public string $name)
    {
    }
}
