<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\AdventureState;
use App\Domain\Day;

/** Where a trip or a trail is in the list on the owner's site: the highest one first. */
final readonly class SitePosition
{
    /** Those under way first, then the latest first; a trail nothing was done of yet after all others. */
    public static function of(AdventureState $state, ?Day $last): string
    {
        return match ($state) {
            AdventureState::Ongoing => '2',
            AdventureState::Finished => '1',
            AdventureState::Planned => '0',
        } . ' ' . $last?->asString();
    }
}
