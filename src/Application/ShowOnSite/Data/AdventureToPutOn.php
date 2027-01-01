<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

use App\Application\ShowLakes\ReadModel\ShownLake;
use App\Application\ShowTrail\ReadModel\ShownTrail;
use App\Application\ShowTrip\ReadModel\ShownTrip;

/** What is put on the site, and its page as the owner sees it. */
final readonly class AdventureToPutOn
{
    public function __construct(public Checked $checked, public ShownTrip|ShownTrail|ShownLake|NoAnswer $shown)
    {
    }
}
