<?php

declare(strict_types=1);

namespace App\Presentation\Cli\Fill;

use Symfony\Component\Console\Attribute\Option;

/** `plans:fill [--trip=<id>] [--again]`. */
final readonly class FillInput
{
    public function __construct(
        #[Option('The trip to fill. Left out: the document makes one')]
        public ?string $trip = null,
        #[Option('Change the plan of a trip that has one already')]
        public bool $again = false,
    ) {
    }
}
