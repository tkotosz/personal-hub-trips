<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;
use Throwable;

/** A source did not give what was asked for: nothing of it counts, and it is asked again later. */
final class SourceUnavailable extends RuntimeException
{
    public function __construct(string $reason, ?Throwable $previous = null)
    {
        parent::__construct($reason, 0, $previous);
    }
}
