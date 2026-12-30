<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An activity, as the service activities knows it. */
final readonly class Activity
{
    /**
     * @param list<string> $route encoded lines (`EncodedLine`)
     * @param list<TownReached> $towns in the order they were reached
     * @param list<SummitReached> $summits in the order they were reached
     */
    public function __construct(
        public HubId $id,
        public string $sport,
        public string $name,
        public DateTimeImmutable $startedAt,
        public int $durationSeconds,
        public float $distanceMeters,
        public ?float $elevationGainMeters,
        public array $route,
        public ?Weather $weather,
        public array $towns,
        public array $summits,
    ) {
    }

    /** On a trainer, in the world of a game: never part of a trip. */
    public function isVirtual(): bool
    {
        return str_contains($this->sport, 'virtual');
    }

    /** Another when it was recorded or read anew: what was kept of the old recording no longer counts. */
    public function version(): string
    {
        return implode(' ', [
            $this->startedAt->getTimestamp(),
            $this->durationSeconds,
            (int) round($this->distanceMeters),
        ]);
    }
}
