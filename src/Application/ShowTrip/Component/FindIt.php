<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\FindTrip;
use App\Application\ShowTrip\Data\TripQuery;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;

final readonly class FindIt
{
    public function __construct(private FindTrip $find)
    {
    }

    public function __invoke(TripQuery $query): Trip|NoSuchTrip
    {
        return $this->find->by($query->id);
    }
}
