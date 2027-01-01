<?php

declare(strict_types=1);

namespace App\Domain;

/** Which bytes of a clip are asked for: from the first to the last one, both included. */
final readonly class ClipRange
{
    /**
     * @param ?int $first null: the last ones, as many as `$last` says
     * @param ?int $last null: to its end
     */
    public function __construct(public ?int $first, public ?int $last)
    {
    }

    /** @return ?array{int, int} the first and the last of them in a clip of that size; null: it has none of them */
    public function within(int $size): ?array
    {
        $first = $this->first ?? max(0, $size - (int) $this->last);
        $last = $this->first === null ? $size - 1 : min($this->last ?? $size, $size - 1);

        return $first <= $last ? [$first, $last] : null;
    }
}
