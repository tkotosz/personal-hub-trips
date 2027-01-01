<?php

declare(strict_types=1);

namespace App\Application\ShowPlanPictures;

use App\Application\ShowPlanPictures\Component\FindThem;
use App\Application\ShowPlanPictures\Data\PicturesQuery;
use App\Application\ShowPlanPictures\ReadModel\PlanPictures;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the pictures of the sights of a plan. They are heavy, so the plan is shown without them. */
final readonly class ShowPlanPictures
{
    /** @return Pipeline<PicturesQuery, PlanPictures, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PicturesQuery::class, 'Show plan pictures')
            ->pipe(FindThem::class);
    }
}
