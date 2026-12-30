<?php

declare(strict_types=1);

namespace App\Application\RenewShare\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Every copy is as its trip is. */
final readonly class NothingToRenew implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
