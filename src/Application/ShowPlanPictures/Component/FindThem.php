<?php

declare(strict_types=1);

namespace App\Application\ShowPlanPictures\Component;

use App\Application\ShowPlanPictures\Data\PicturesQuery;
use App\Application\ShowPlanPictures\ReadModel\PlanPictures;
use App\Domain\Plan\TripPlans;

final readonly class FindThem
{
    public function __construct(private TripPlans $plans)
    {
    }

    public function __invoke(PicturesQuery $query): PlanPictures
    {
        return new PlanPictures($this->plans->pictures($query->trip));
    }
}
