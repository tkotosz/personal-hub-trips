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
     * @param ?DateTimeImmutable $recordedUntil the end of its recording; null when that was not read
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
        public ?DateTimeImmutable $recordedUntil = null,
    ) {
    }

    /**
     * Whether its day was over for 24 hours, and it as well: one can go on past midnight. Until then the owner's site
     * says nothing of it. How long it took leaves out its pauses, the end of its recording does not.
     */
    public function isLongOver(TimeZone $zone, DateTimeImmutable $now): bool
    {
        $end = max($this->startedAt->modify("+$this->durationSeconds seconds"), $this->recordedUntil);

        return Day::of($this->startedAt, $zone)->isLongOver($zone, $now)
            && $now->getTimestamp() - $end->getTimestamp() >= Day::SECONDS_LATER;
    }

    /** From its start to its end. */
    public function span(): Span
    {
        return new Span($this->startedAt, $this->startedAt->modify('+' . ($this->durationSeconds + 1) . ' seconds'));
    }

    /**
     * @param list<TownReached> $towns
     * @param list<SummitReached> $summits
     */
    public function reaching(array $towns, array $summits): self
    {
        return new self(
            $this->id,
            $this->sport,
            $this->name,
            $this->startedAt,
            $this->durationSeconds,
            $this->distanceMeters,
            $this->elevationGainMeters,
            $this->route,
            $this->weather,
            $towns,
            $summits,
            $this->recordedUntil,
        );
    }

    public function recordedUntil(?DateTimeImmutable $end): self
    {
        return new self(
            $this->id,
            $this->sport,
            $this->name,
            $this->startedAt,
            $this->durationSeconds,
            $this->distanceMeters,
            $this->elevationGainMeters,
            $this->route,
            $this->weather,
            $this->towns,
            $this->summits,
            $end,
        );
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
