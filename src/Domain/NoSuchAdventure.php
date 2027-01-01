<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** No trip, no trail and no lake has this id. */
final readonly class NoSuchAdventure implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
