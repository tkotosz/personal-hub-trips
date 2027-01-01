<?php

declare(strict_types=1);

namespace App\Application\ShowLakes\Data;

use App\Domain\Activity;
use App\Domain\Asked;
use App\Domain\Lake;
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

    /** @param list<Lake> $lakes the same, as they are now */
    public function with(array $lakes): self
    {
        return new self($this->found->with($lakes), $this->activities, $this->photos);
    }
}
