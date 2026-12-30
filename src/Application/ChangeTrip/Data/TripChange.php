<?php

declare(strict_types=1);

namespace App\Application\ChangeTrip\Data;

/** What is null stays as it is. */
final readonly class TripChange
{
    public function __construct(
        public string $id,
        public ?string $name = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $timeZone = null,
        /** An empty text takes it away. */
        public ?string $text = null,
        public ?string $coverPhotoId = null,
    ) {
    }
}
