<?php

declare(strict_types=1);

namespace App\Application\RenewCopy\Data;

use Turnout\Pipeline\BrokenPipe;

/** In place of what the copy was made of: a service it needs did not answer, or it could not be kept. */
final readonly class NotMade
{
    public function __construct(public BrokenPipe $why)
    {
    }
}
