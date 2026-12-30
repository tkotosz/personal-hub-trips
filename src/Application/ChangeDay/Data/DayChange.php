<?php

declare(strict_types=1);

namespace App\Application\ChangeDay\Data;

/** What is null stays as it is; an empty text takes it away. */
final readonly class DayChange
{
    public function __construct(
        public string $trip,
        public string $day,
        public ?string $title = null,
        public ?string $note = null,
    ) {
    }
}
