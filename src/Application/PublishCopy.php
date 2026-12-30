<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Shares;
use Psr\Clock\ClockInterface;

/** Puts what guests see in step with the trip as it was just put together. */
final readonly class PublishCopy
{
    public function __construct(private Shares $shares, private ClockInterface $clock)
    {
    }

    public function __invoke(ShownTrip $shown): ShownTrip
    {
        // null: the owner stopped sharing it meanwhile
        if ($shown->share !== null) {
            $this->shares->publish($shown->share, GuestCopy::of($shown, $shown->share), $this->clock->now());
        }

        return $shown;
    }
}
