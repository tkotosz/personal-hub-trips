<?php

declare(strict_types=1);

namespace App\Application\MakePreview\Error;

use Tkotosz\NoThrow\NoThrow;
use Turnout\Pipeline\DomainError;

/** Every cover has its preview, or was tried a short while ago. */
final readonly class NothingToMake implements DomainError
{
    #[NoThrow]
    public function __construct()
    {
    }
}
