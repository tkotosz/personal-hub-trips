<?php

declare(strict_types=1);

namespace App\Application\ShowTrip\Component;

use App\Application\FindTrip;
use App\Application\ShowTrip\Data\FoundTrip;
use App\Application\ShowTrip\Data\TripQuery;
use App\Domain\AdventureId;
use App\Domain\NoSuchTrip;
use App\Domain\Shares;
use App\Domain\SitePages;
use App\Domain\Uuid;

final readonly class FindIt
{
    public function __construct(private FindTrip $find, private Shares $shares, private SitePages $pages)
    {
    }

    public function __invoke(TripQuery $query): FoundTrip|NoSuchTrip
    {
        // read first: a change of the trip in between then makes a copy for others too old, never too new
        $id = Uuid::from($query->id);
        $share = $id instanceof Uuid ? $this->shares->of($id) : null;
        $page = $id instanceof Uuid ? $this->pages->of(AdventureId::trip($id)) : null;
        $trip = $this->find->by($query->id);

        return $trip instanceof NoSuchTrip ? $trip : new FoundTrip($trip, $share, $page, $query->photosSeen);
    }
}
