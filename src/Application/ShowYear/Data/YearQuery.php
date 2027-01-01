<?php

declare(strict_types=1);

namespace App\Application\ShowYear\Data;

final readonly class YearQuery
{
    public function __construct(public int $year)
    {
    }
}
