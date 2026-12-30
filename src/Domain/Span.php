<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** From a time, that one included, to another, that one not. */
final readonly class Span
{
    public function __construct(public DateTimeImmutable $from, public DateTimeImmutable $to)
    {
    }

    public function holds(DateTimeImmutable $time): bool
    {
        return $time >= $this->from && $time < $this->to;
    }
}
