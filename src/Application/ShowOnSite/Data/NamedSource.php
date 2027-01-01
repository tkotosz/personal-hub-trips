<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

/** Who made a trail, as the owner wrote it. */
final readonly class NamedSource
{
    public function __construct(public string $name, public string $url)
    {
    }
}
