<?php

declare(strict_types=1);

namespace App\Application\RenewSiteLakes\Component;

use App\Application\ShowLakes\ReadModel\ShownLakes;
use App\Application\SiteCopies;

final readonly class PublishList
{
    public function __construct(private SiteCopies $copies)
    {
    }

    public function __invoke(ShownLakes $shown): void
    {
        $this->copies->publishList($shown);
    }
}
