<?php

declare(strict_types=1);

namespace App\Application\ShowYear\ReadModel;

use App\Application\YearTrip;

final readonly class ShownYear
{
    /**
     * @param ?int $daysOff how many the owner has in it; null until they said so
     * @param list<YearTrip> $trips the first one first
     */
    public function __construct(public int $year, public ?int $daysOff, public array $trips)
    {
    }
}
