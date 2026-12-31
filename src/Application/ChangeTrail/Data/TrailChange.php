<?php

declare(strict_types=1);

namespace App\Application\ChangeTrail\Data;

/** What is null stays as it is. */
final readonly class TrailChange
{
    public function __construct(
        public string $id,
        public ?string $name = null,
        /** An empty text takes it away. */
        public ?string $text = null,
        /** 0 takes it away. */
        public ?int $officialMeters = null,
        public ?string $coverPhotoId = null,
    ) {
    }
}
