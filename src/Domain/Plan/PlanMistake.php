<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/** One thing that is wrong in a plan as it was given: where, and what. */
final readonly class PlanMistake
{
    /** @param list<string> $path from the whole to the value: todos, 3, due */
    public function __construct(public array $path, public string $code, public string $message)
    {
    }
}
