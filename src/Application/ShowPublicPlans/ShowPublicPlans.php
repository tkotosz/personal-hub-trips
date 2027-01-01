<?php

declare(strict_types=1);

namespace App\Application\ShowPublicPlans;

use App\Application\ShowPublicPlans\Component\ListThem;
use App\Application\ShowPublicPlans\Data\PublicPlans;
use App\Application\ShowPublicPlans\Data\PublicPlansQuery;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor of the owner's site sees which trips are still to come. */
final readonly class ShowPublicPlans
{
    /** @return Pipeline<PublicPlansQuery, PublicPlans, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicPlansQuery::class, 'Show public plans')
            ->pipe(ListThem::class);
    }
}
