<?php

declare(strict_types=1);

namespace App\Application\ShowPlanPictures\ReadModel;

final readonly class PlanPictures
{
    /** @param array<string, string> $byName WebP in Base64 */
    public function __construct(public array $byName)
    {
    }
}
