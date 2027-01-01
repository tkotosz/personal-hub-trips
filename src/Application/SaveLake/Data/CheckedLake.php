<?php

declare(strict_types=1);

namespace App\Application\SaveLake\Data;

use App\Domain\Activity;
use App\Domain\Lake;

/** What can be saved. */
final readonly class CheckedLake
{
    /**
     * @param Lake $lake as it was; a new one has no water yet
     * @param list<Activity> $activities every one, the first one first; none when the loop stays as it is
     */
    public function __construct(
        public Lake $lake,
        public bool $isNew,
        public LakeValues $values,
        public array $activities = [],
    ) {
    }

    /** @param list<Activity> $activities */
    public function among(array $activities): self
    {
        return new self($this->lake, $this->isNew, $this->values, $activities);
    }
}
