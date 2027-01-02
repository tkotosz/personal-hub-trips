<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/** Where a place goes on the track for Garmin, and what it says there. */
final readonly class MovedPlace
{
    /**
     * @param int $after the point of the track it is at, counted through all of its pieces
     * @param bool $isNew whether the track gets a new point for it, after that one
     * @param ?float $height of a new point
     */
    public function __construct(
        public int $after,
        public bool $isNew,
        public float $latitude,
        public float $longitude,
        public ?float $height,
        public float $along,
        public string $name = '',
        public string $text = '',
    ) {
    }

    public function saying(string $name, string $text): self
    {
        return new self(
            $this->after,
            $this->isNew,
            $this->latitude,
            $this->longitude,
            $this->height,
            $this->along,
            $name,
            $text,
        );
    }
}
