<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Neither a trip nor a trail has this id. */
final readonly class NoSuchAdventure implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
