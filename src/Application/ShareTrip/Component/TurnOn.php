<?php

declare(strict_types=1);

namespace App\Application\ShareTrip\Component;

use App\Application\FindTrip;
use App\Application\ShareTrip\Data\TripToShare;
use App\Application\ShowTrip\Data\TripQuery;
use App\Domain\NoSuchTrip;
use App\Domain\Share;
use App\Domain\Shares;
use Psr\Clock\ClockInterface;

final readonly class TurnOn
{
    public function __construct(private FindTrip $find, private Shares $shares, private ClockInterface $clock)
    {
    }

    public function __invoke(TripToShare $command): TripQuery|NoSuchTrip
    {
        $trip = $this->find->by($command->tripId);
        if ($trip instanceof NoSuchTrip) {
            return $trip;
        }
        $share = $this->shares->of($trip->id);
        $this->shares->keep(new Share(
            $trip->id,
            $share->address ?? $this->shares->nextAddress(),
            $command->withPhotos,
            $command->withNotes,
            $share->sharedAt ?? $this->clock->now(),
        ));

        return new TripQuery($command->tripId);
    }
}
