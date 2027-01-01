<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/** An activity, as the service activities knows it. */
final readonly class Activity
{
    /** One that began before is over, also while nobody can say when it ended. */
    private const string LONG_AGO = '-14 days';
    /** The owner takes photos of it also while they get ready, and once they have arrived. */
    private const string AROUND = '30 minutes';

    /**
     * @param list<string> $route encoded lines (`EncodedLine`)
     * @param list<TownReached> $towns in the order they were reached
     * @param list<SummitReached> $summits in the order they were reached
     * @param ?DateTimeImmutable $endedAt with its pauses, as its recording says (`endingWith()`); null while that is
     *     not known
     * @param bool $isOffSite whether the owner keeps it off their site, as the service activities was told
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
        public ?DateTimeImmutable $endedAt = null,
        public bool $isOffSite = false,
    ) {
    }

    /**
     * Whether its day was over for 24 hours, and it as well: one can go on past midnight. Until then the owner's site
     * says nothing of it, nor while it is not known when it ended.
     */
    public function isLongOver(TimeZone $zone, DateTimeImmutable $now): bool
    {
        return Day::of($this->startedAt, $zone)->isLongOver($zone, $now) && ($this->endedAt === null
            ? $this->isFromLongAgo($now)
            : $now->getTimestamp() - $this->endedAt->getTimestamp() >= Day::SECONDS_LATER);
    }

    /** Whether it is over for sure: its recording does not have to be read to know that. */
    public function isFromLongAgo(DateTimeImmutable $now): bool
    {
        return $this->startedAt <= $now->modify(self::LONG_AGO);
    }

    /** From its start, as long as it took without its pauses. */
    public function span(): Span
    {
        return new Span($this->startedAt, $this->startedAt->modify('+' . ($this->durationSeconds + 1) . ' seconds'));
    }

    /**
     * When a photo was taken that the owner may choose for it: on its day, what came before and after it included. One
     * around midnight goes on until it ended, where that is known, and has a while before and after it as well.
     */
    public function spanOfChoice(TimeZone $zone): Span
    {
        $span = $this->span();
        $day = Day::of($this->startedAt, $zone)->in($zone);

        return new Span(
            min($day->from, $span->from->modify('-' . self::AROUND)),
            max($day->to, max($span->to, $this->endedAt ?? $span->to)->modify('+' . self::AROUND)),
        );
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
            $this->endedAt,
            $this->isOffSite,
        );
    }

    /**
     * With when it ended. How long it took leaves out its pauses, its recording does not.
     *
     * @param ?Recording $recording null when it could not be read: then nobody knows
     */
    public function endingWith(?Recording $recording): self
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
            $recording === null
                ? null
                : max($this->startedAt->modify("+$this->durationSeconds seconds"), $recording->end),
            $this->isOffSite,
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
