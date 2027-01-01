<?php

declare(strict_types=1);

namespace App\Application\MakePreview\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** The large picture of a cover is not there, or is none that can be read. It is tried again later. */
final readonly class NoPreviewOfIt implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
