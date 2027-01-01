<?php

declare(strict_types=1);

namespace App\Application\ShowAdventures\ReadModel;

use App\Domain\AdventureState;
use App\Domain\Day;
use App\Domain\Name;
use App\Domain\Photo;
use App\Domain\Uuid;

/** A trip or a trail in the list of them. */
final readonly class ListedAdventure
{
    /**
     * @param ?ListedTrail $trail null for a trip
     * @param ?Day $from the first day; null for a trail nothing was done of yet, and so is the last one
     */
    public function __construct(
        public Uuid $id,
        public Name $name,
        public ?ListedTrail $trail,
        public ?Day $from,
        public ?Day $to,
        public AdventureState $state,
        public ?Photo $cover,
        public bool $isShared,
        public bool $isOnSite,
        public bool $isPlanned,
    ) {
    }
}
