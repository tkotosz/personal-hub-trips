<?php

declare(strict_types=1);

namespace App\Domain;

/** The copy of a trip, a trail or a lake that visitors of the owner's site get: they never reach what it was made of. */
final readonly class PublicCopy
{
    /**
     * @param ?array<string, mixed> $card what a list of adventures needs; null for a lake, which is in none
     * @param array<string, mixed> $content what its page needs
     * @param ?string $position where it is in the list: the highest one first; null for a lake
     * @param array<string, Photo> $pictures the photos in it, by the names visitors know them by
     * @param ?string $cover the name of the one of them that is its cover
     */
    public function __construct(
        public ?array $card,
        public array $content,
        public ?string $position,
        public array $pictures,
        public ?string $cover,
    ) {
    }

    /** What its preview is made of; null while it has no cover, or there is no large picture of that one. */
    public function cover(): ?Cover
    {
        $file = $this->cover === null ? null : ($this->pictures[$this->cover] ?? null)?->largeFile;

        return $this->cover === null || $file === null ? null : new Cover($this->cover, $file);
    }
}
