<?php

declare(strict_types=1);

namespace App\Application\RenewCopy\Component;

use App\Application\RenewCopy\Data\NextCopy;
use App\Application\RenewCopy\Error\NothingToRenew;
use App\Domain\AdventureId;
use App\Domain\Renewals;
use Psr\Clock\ClockInterface;

final readonly class FindNext
{
    public function __construct(private Renewals $renewals, private ClockInterface $clock)
    {
    }

    public function __invoke(NextCopy $command): AdventureId|NothingToRenew
    {
        $now = $this->clock->now();

        return $this->renewals->next($now->modify('-1 hour'), $now->modify('-2 minutes'), $now) ?? new NothingToRenew();
    }
}
