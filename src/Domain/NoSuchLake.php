<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No lake has this id. */
final readonly class NoSuchLake implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
