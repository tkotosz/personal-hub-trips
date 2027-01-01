<?php

declare(strict_types=1);

namespace App\Application\ShowOnSite\Data;

use Turnout\Pipeline\BrokenPipe;

/** In place of the page as the owner sees it: a service it needs did not answer. */
final readonly class NoAnswer
{
    public function __construct(public BrokenPipe $why)
    {
    }
}
