<?php

declare(strict_types=1);

namespace App\Domain;

/** The copy of a trip or a trail that visitors of the owner's site get: they never reach what it was made of. */
final readonly class PublicCopy
{
    /**
     * @param array<string, mixed> $card what a list of adventures needs
     * @param array<string, mixed> $content what its page needs
     * @param string $position where it is in the list: the highest one first
     * @param array<string, Photo> $pictures the photos in it, by the names visitors know them by
     */
    public function __construct(
        public array $card,
        public array $content,
        public string $position,
        public array $pictures,
    ) {
    }
}
