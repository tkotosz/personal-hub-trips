<?php

declare(strict_types=1);

namespace App\Application\FindPublicAddress;

use App\Application\FindPublicAddress\Component\FindCard;
use App\Application\FindPublicAddress\Data\PublicAddressQuery;
use App\Domain\NoSuchPage;
use App\Domain\PublicPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: what an address on the owner's site leads to, one that was changed since too. */
final readonly class FindPublicAddress
{
    /** @return Pipeline<PublicAddressQuery, PublicPage, NoSuchPage|BrokenPipe> its card */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicAddressQuery::class, 'Find public address')
            ->pipe(FindCard::class);
    }
}
