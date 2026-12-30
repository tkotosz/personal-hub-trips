<?php

declare(strict_types=1);

namespace App\Domain;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** A value that could not be read: which field, and why. */
final readonly class InvalidValue implements DomainError
{
    #[NoThrow]
    public function __construct(
        public string $field,
        public string $code,
        public string $message,
    ) {
    }
}
