<?php

declare(strict_types=1);

namespace App\Application\RenewCopy\Component;

use App\Application\RenewCopy\Data\NotMade;
use App\Application\RenewCopy\Data\RenewedCopy;
use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\SiteCopies;
use App\Domain\Activities;
use App\Domain\AdventureKind;
use Turnout\Pipeline\BrokenPipe;

/**
 * A ride the owner keeps off the site is gone from the page of a lake within the hour also while the photos are out of
 * reach: then only what is said about the rides is put in place. The copy still waits to be made.
 */
final readonly class FollowRides
{
    public function __construct(private Activities $activities, private SiteCopies $copies)
    {
    }

    public function __invoke(RenewedCopy $copy): ShownTrip|ShownTrail|ShownLake|BrokenPipe
    {
        if (!$copy->made instanceof NotMade) {
            return $copy->made;
        }
        if ($copy->adventure->kind === AdventureKind::Lake) {
            $this->copies->followRides($copy->adventure, $this->activities->all());
        }

        return $copy->made->why;
    }
}
