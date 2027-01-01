<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\ShowTrip\Data\CountedTrip;
use App\Application\ShowTrip\Data\FoundTrip;
use App\Domain\Day;
use App\Domain\Photos;
use App\Domain\Span;

final readonly class CountPhotos
{
    public function __construct(private Photos $photos)
    {
    }

    public function __invoke(FoundTrip $found): CountedTrip
    {
        $trip = $found->trip;

        return new CountedTrip($trip, array_combine(
            array_map(static fn (Day $day): string => $day->asString(), $trip->period->days),
            $this->photos->count(array_map(
                static fn (Day $day): Span => $day->in($trip->zone),
                $trip->period->days,
            )),
        ), $found->share, $found->site, $found->photosSeen);
    }
}
