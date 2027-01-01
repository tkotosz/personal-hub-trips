<?php

declare(strict_types=1);

namespace App\Application\RenewSiteLakes\Component;

use App\Application\RenewCopy\Error\NothingToRenew;
use App\Application\RenewSiteLakes\Data\NextSiteLakes;
use App\Application\ShowLakes\Data\LakesQuery;
use App\Domain\SiteLakes;
use Psr\Clock\ClockInterface;

/** All lakes, without their photos: the list has none. */
final readonly class AskWhenDue
{
    public function __construct(private SiteLakes $list, private ClockInterface $clock)
    {
    }

    public function __invoke(NextSiteLakes $command): LakesQuery|NothingToRenew
    {
        return $this->list->isDue($this->clock->now()->modify('-1 hour'))
            ? new LakesQuery(null, withPhotos: false, withPhotoCounts: false)
            : new NothingToRenew();
    }
}
