<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** A trip that everyone with its address can see, and what they see of it. */
final readonly class Share
{
    public function __construct(
        public Uuid $trip,
        public ShareAddress $address,
        /** With the photos and what stands under them. */
        public bool $withPhotos,
        /** With the text about the trip and the notes of its days. */
        public bool $withNotes,
        public DateTimeImmutable $sharedAt,
        /** Goes up with every change of the trip or of what is shown: which state a copy was made of. */
        public int $state = 0,
    ) {
    }
}
