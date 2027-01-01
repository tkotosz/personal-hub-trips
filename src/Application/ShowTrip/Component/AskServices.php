<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\ShowTrip\Data\AskedTrip;
use App\Application\ShowTrip\Data\FoundTrip;
use App\Domain\Activities;
use App\Domain\Day;
use App\Domain\Photos;
use App\Domain\Span;

/** Everything the page needs of the other services, asked for at the same time. */
final readonly class AskServices
{
    public function __construct(private Activities $activities, private Photos $photos)
    {
    }

    public function __invoke(FoundTrip $found): AskedTrip
    {
        $trip = $found->trip;
        $photos = $this->photos->of($trip->photos());
        $counts = $this->photos->count(array_map(
            static fn (Day $day): Span => $day->in($trip->zone),
            $trip->period->days,
        ));
        // the photos are on their way while this waits
        $activities = $this->activities->in($trip->period->in($trip->zone));

        return new AskedTrip(
            $trip,
            $activities,
            $photos,
            array_combine(
                array_map(static fn (Day $day): string => $day->asString(), $trip->period->days),
                $counts->answer(),
            ),
            $found->share,
            $found->site,
            $found->photosSeen,
        );
    }
}
