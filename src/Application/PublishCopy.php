<?php

declare(strict_types=1);

namespace App\Application;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Domain\Shares;
use Psr\Clock\ClockInterface;

/**
 * Puts what others see in step with the trip, the trail or the lake as it was just put together: the guests of a shared
 * trip, and the visitors of the owner's site.
 */
final readonly class PublishCopy
{
    public function __construct(
        private ReadThumbnails $thumbnails,
        private Shares $shares,
        private PlanForGuests $plans,
        private SiteCopies $site,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(ShownTrip|ShownTrail|ShownLake $shown): void
    {
        $shown = ($this->thumbnails)($shown);
        // null: the owner stopped sharing it meanwhile
        if ($shown instanceof ShownTrip && $shown->share !== null) {
            $this->shares->publish(
                $shown->share,
                GuestCopy::of($shown, $shown->share, $this->plans->of($shown, $shown->share)),
                $this->clock->now(),
            );
        }
        if ($shown->site !== null) {
            $this->site->publish($shown, $shown->site->state);
        }
    }
}
