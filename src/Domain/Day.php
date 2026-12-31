<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Safe\DateTimeImmutable as SafeDateTimeImmutable;

/** A day of the calendar. */
final readonly class Day
{
    /** How long after the end of something the owner's site may say it. */
    public const int SECONDS_LATER = 86_400;

    private function __construct(private string $day)
    {
    }

    public static function from(string $day, string $field): self|InvalidValue
    {
        $time = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));

        return $time !== false && $time->format('Y-m-d') === $day
            ? new self($day)
            : new InvalidValue($field, 'INVALID', 'A day is written as 2026-05-01.');
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(string $day): self
    {
        $valid = self::from($day, 'day');

        return $valid instanceof self ? $valid : throw new RuntimeException("Stored day \"$day\" is not one");
    }

    /** The one it was by the clocks there. */
    public static function of(DateTimeImmutable $time, TimeZone $zone): self
    {
        return new self($time->setTimezone($zone->zone())->format('Y-m-d'));
    }

    public function asString(): string
    {
        return $this->day;
    }

    public function equals(self $other): bool
    {
        return $this->day === $other->day;
    }

    public function isBefore(self $other): bool
    {
        return $this->day < $other->day;
    }

    public function next(): self
    {
        $noon = new SafeDateTimeImmutable("$this->day 12:00", new DateTimeZone('UTC'));

        return new self($noon->modify('+1 day')->format('Y-m-d'));
    }

    /** Whether it was over for 24 hours, by the clocks there: until then the owner's site says nothing of it. */
    public function isLongOver(TimeZone $zone, DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() - $this->in($zone)->to->getTimestamp() >= self::SECONDS_LATER;
    }

    /** From its midnight to the next one, by the clocks there: 23 or 25 hours when they change. */
    public function in(TimeZone $zone): Span
    {
        return new Span(
            new SafeDateTimeImmutable($this->day, $zone->zone()),
            new SafeDateTimeImmutable($this->next()->day, $zone->zone()),
        );
    }
}
