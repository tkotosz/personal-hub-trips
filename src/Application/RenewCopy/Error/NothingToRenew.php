<?php

declare(strict_types=1);

namespace App\Application\RenewCopy\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Every copy is as what it was made of. */
final readonly class NothingToRenew implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
