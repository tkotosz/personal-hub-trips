<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Renew;

use Symfony\Component\Console\Attribute\Option;

/** `shares:renew [--once] [--pause=5]`. */
final readonly class RenewInput
{
    /** @param int<0, 3600> $pause */
    public function __construct(
        #[Option('One round, then stop (for tests and by hand)')]
        public bool $once = false,
        #[Option('Seconds between two rounds')]
        public int $pause = 5,
    ) {
    }
}
