<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Shares;
use Psr\Clock\ClockInterface;

/**
 * Puts what others see in step with the trip or the trail as it was just put together: the guests of a shared trip, and
 * the visitors of the owner's site.
 */
final readonly class PublishCopy
{
    public function __construct(private Shares $shares, private SiteCopies $site, private ClockInterface $clock)
    {
    }

    public function __invoke(ShownTrip|ShownTrail $shown): void
    {
        // null: the owner stopped sharing it meanwhile
        if ($shown instanceof ShownTrip && $shown->share !== null) {
            $this->shares->publish($shown->share, GuestCopy::of($shown, $shown->share), $this->clock->now());
        }
        if ($shown->site !== null) {
            $this->site->publish($shown, $shown->site->state);
        }
    }
}
