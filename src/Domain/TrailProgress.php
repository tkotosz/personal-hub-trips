<?php

declare(strict_types=1);

namespace App\Domain;

/** How far a trail is: measured on its line, never declared. */
final readonly class TrailProgress
{
    /** @param list<StageProgress> $stages */
    private function __construct(public array $stages, private bool $isBegun)
    {
    }

    /** @param list<Passage> $passages of the activities that were part of it */
    public static function of(TrailLine $line, array $passages): self
    {
        $by = [];
        foreach ($passages as $passage) {
            $by += array_fill_keys($passage->points, true);
        }
        $stages = [];
        $first = 0;
        foreach ($line->stages as $stage) {
            $points = array_values(array_filter(
                array_keys($stage->points),
                static fn (int $point): bool => isset($by[$first + $point]),
            ));
            $stages[] = new StageProgress($stage, $points);
            $first += count($stage->points);
        }

        return new self($stages, $passages !== []);
    }

    public function doneMeters(): float
    {
        return array_sum(array_map(static fn (StageProgress $stage): float => $stage->doneMeters(), $this->stages));
    }

    public function doneStages(): int
    {
        return count(array_filter($this->stages, static fn (StageProgress $stage): bool => $stage->isDone()));
    }

    public function state(): AdventureState
    {
        return match (true) {
            !$this->isBegun => AdventureState::Planned,
            $this->doneStages() === count($this->stages) => AdventureState::Finished,
            default => AdventureState::Ongoing,
        };
    }
}
