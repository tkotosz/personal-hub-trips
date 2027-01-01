<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A clip has no such bytes. */
final readonly class PastItsEnd implements DomainError
{
    /** @param int $size how many it has */
    #[NoThrow]
    public function __construct(public int $size)
    {
    }
}
