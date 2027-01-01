<?php

declare(strict_types=1);

namespace App\Application\AllowDaysOff\Data;

final readonly class DaysToAllow
{
    public function __construct(public int $year, public int $days)
    {
    }
}
