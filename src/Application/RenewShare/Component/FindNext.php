<?php

declare(strict_types=1);

namespace App\Application\RenewShare\Component;

use App\Application\RenewShare\Data\NextShare;
use App\Application\RenewShare\Error\NothingToRenew;
use App\Application\ShowTrip\Data\TripQuery;
use App\Domain\Shares;
use Psr\Clock\ClockInterface;

final readonly class FindNext
{
    public function __construct(private Shares $shares, private ClockInterface $clock)
    {
    }

    public function __invoke(NextShare $command): TripQuery|NothingToRenew
    {
        $now = $this->clock->now();
        $share = $this->shares->nextToRenew($now->modify('-1 hour'), $now);

        return $share === null ? new NothingToRenew() : new TripQuery($share->trip->asString());
    }
}
