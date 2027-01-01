<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Data;

use App\Domain\Activity;
use App\Domain\Asked;
use App\Domain\Photo;

/** The lakes, and what the other services say. */
final readonly class AskedLakes
{
    /**
     * @param list<Activity> $activities every one, the first one first
     * @param Asked<array<string, Photo>> $photos those the owner chose, by id; none when nobody wants them
     */
    public function __construct(public FoundLakes $found, public array $activities, public Asked $photos)
    {
    }
}
