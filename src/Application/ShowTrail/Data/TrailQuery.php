<?php

declare(strict_types=1);

namespace App\Application\ShowTrail\Data;

final readonly class TrailQuery
{
    public function __construct(public string $id)
    {
    }
}
