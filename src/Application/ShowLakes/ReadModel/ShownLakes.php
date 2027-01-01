<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\ReadModel;

use App\Domain\SiteLakeList;

final readonly class ShownLakes
{
    /** @param list<ShownLake> $lakes the longest loop first; the one that was asked for */
    public function __construct(public SiteLakeList $list, public array $lakes)
    {
    }
}
