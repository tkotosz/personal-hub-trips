<?php

declare(strict_types=1);

namespace App\Domain;

/** What was asked for of a clip. */
final readonly class ClipPart
{
    /**
     * @param ?int $first its first byte in the clip; null: all of the clip was asked for
     * @param int $length how many bytes it has
     * @param int $size how many the whole clip has
     * @param iterable<string> $bytes read from the hub's files only as they are taken
     */
    public function __construct(
        public ?int $first,
        public int $length,
        public int $size,
        public iterable $bytes,
    ) {
    }
}
