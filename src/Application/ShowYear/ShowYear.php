<?php

declare(strict_types=1);

namespace App\Application\ShowYear;

use App\Application\ShowYear\Component\ListThem;
use App\Application\ShowYear\Data\YearQuery;
use App\Application\ShowYear\ReadModel\ShownYear;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the trips of a year, planned, under way and finished, and the days off in it. */
final readonly class ShowYear
{
    /** @return Pipeline<YearQuery, ShownYear, BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(YearQuery::class, 'Show year')
            ->pipe(ListThem::class);
    }
}
