<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Renew;

use Turnout\Pipeline\Report;

/** A round is over: answered Stop when the command is asked to stop (Ctrl+C, SIGTERM). */
final readonly class RoundDone implements Report
{
    public function __construct(public int $number)
    {
    }
}
