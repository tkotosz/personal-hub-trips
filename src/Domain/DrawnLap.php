<?php

declare(strict_types=1);

namespace App\Domain;

/** A lap with what its rides say about it. */
final readonly class DrawnLap
{
    /** @param list<Day> $days those it was ridden on by the clocks there, at least one, the first one first */
    public function __construct(
        public Lap $lap,
        public FoundLap $found,
        public array $days,
        public bool $isFastest,
    ) {
    }

    public function name(): string
    {
        return $this->lap->title->orNull() ?? $this->found->rides[0]->name;
    }

    public function from(): Day
    {
        return $this->days[0];
    }

    public function to(): Day
    {
        return $this->days[count($this->days) - 1];
    }

    /** Whether its time can be compared: it took one day, was no part of a ride, and nothing speaks against it. */
    public function mayBeFastest(): bool
    {
        return count($this->days) === 1 && !$this->found->isPart && $this->lap->notFastest->isNone();
    }

    public function asFastest(): self
    {
        return clone($this, ['isFastest' => true]);
    }
}
