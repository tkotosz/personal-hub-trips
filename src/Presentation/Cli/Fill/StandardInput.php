<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Fill;

use function Safe\file_get_contents;

/** What is piped into the command. */
final readonly class StandardInput
{
    public function __construct(private string $from = 'php://stdin')
    {
    }

    public function read(): string
    {
        return file_get_contents($this->from);
    }
}
