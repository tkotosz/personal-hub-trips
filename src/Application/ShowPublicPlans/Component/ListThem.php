<?php

declare(strict_types=1);

namespace App\Application\ShowPublicPlans\Component;

use App\Application\ShowPublicPlans\Data\PublicPlans;
use App\Application\ShowPublicPlans\Data\PublicPlansQuery;
use App\Domain\PublicPages;
use Psr\Clock\ClockInterface;

final readonly class ListThem
{
    public function __construct(private PublicPages $pages, private ClockInterface $clock)
    {
    }

    public function __invoke(PublicPlansQuery $query): PublicPlans
    {
        return new PublicPlans($this->pages->plans($this->clock->now()));
    }
}
