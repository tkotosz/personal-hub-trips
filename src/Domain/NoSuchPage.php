<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Nothing on the owner's site is there: it never was, or it was taken off. */
final readonly class NoSuchPage implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
