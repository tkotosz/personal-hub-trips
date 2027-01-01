<?php

declare(strict_types=1);

namespace App\Domain;

/** A way around a lake, as it was ridden. */
final readonly class FoundLap
{
    /**
     * @param list<Activity> $rides at least one, the first one first
     * @param bool $isPart whether it was only a part of its ride: how long it took and what was climbed are its share
     *     of those of the ride then
     * @param ?float $elevationGainMeters null when it is not known of one of them
     * @param list<string> $route encoded lines (`EncodedLine`)
     */
    public function __construct(
        public array $rides,
        public bool $isPart,
        public float $distanceMeters,
        public int $durationSeconds,
        public ?float $elevationGainMeters,
        public array $route,
    ) {
    }

    /** How long the whole ride was, when this was only a part of it. */
    public function rideMeters(): ?float
    {
        return $this->isPart ? $this->rides[0]->distanceMeters : null;
    }

    /** When a photo was taken that the owner may choose for it: on the days of its rides, and between them. */
    public function spanOfChoice(TimeZone $zone): Span
    {
        return new Span(
            $this->rides[0]->spanOfChoice($zone)->from,
            $this->rides[count($this->rides) - 1]->spanOfChoice($zone)->to,
        );
    }

    /** Whether the owner keeps one of its rides off their site. */
    public function isOffSite(): bool
    {
        return array_any($this->rides, static fn (Activity $ride): bool => $ride->isOffSite);
    }
}
