<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No trip has this id. */
final readonly class NoSuchTrip implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
