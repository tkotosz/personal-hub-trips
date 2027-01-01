<?php

declare(strict_types=1);

namespace App\Application\ChangeLap\Data;

/** What is null stays as it is. */
final readonly class LapChange
{
    public function __construct(
        public string $lake,
        public string $lap,
        /** False: it was none. True: it was one after all. */
        public ?bool $isLap = null,
        /** An empty one: it has the name of its first ride again. */
        public ?string $title = null,
        /** An empty one: it may be the fastest again. */
        public ?string $notFastestBecause = null,
    ) {
    }
}
