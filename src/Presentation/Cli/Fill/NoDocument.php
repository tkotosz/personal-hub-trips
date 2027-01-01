<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Fill;

use Turnout\Pipeline\DomainError;

/** What came in is no JSON. */
final readonly class NoDocument implements DomainError
{
}
