<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;
use RuntimeException;

/** The days of a trip, from its first to its last. */
final readonly class Period
{
    public const int LONGEST = 60;

    /** @param non-empty-list<Day> $days */
    private function __construct(public array $days)
    {
    }

    public static function from(Day $first, Day $last): self|InvalidValue
    {
        if ($last->isBefore($first)) {
            return new InvalidValue('to', 'BEFORE_START', 'The last day is not before the first.');
        }
        $days = [$first];
        while ($days[count($days) - 1]->isBefore($last)) {
            if (count($days) === self::LONGEST) {
                return new InvalidValue('to', 'TOO_LONG', sprintf('A trip has at most %d days.', self::LONGEST));
            }
            $days[] = $days[count($days) - 1]->next();
        }

        return new self($days);
    }

    /** For values from a trusted store: a mistake there is a bug. */
    public static function fromTrusted(Day $first, Day $last): self
    {
        $valid = self::from($first, $last);

        return $valid instanceof self ? $valid : throw new RuntimeException('Stored days of a trip are not a period');
    }

    public function first(): Day
    {
        return $this->days[0];
    }

    public function last(): Day
    {
        return $this->days[count($this->days) - 1];
    }

    public function equals(self $other): bool
    {
        return $this->first()->equals($other->first()) && $this->last()->equals($other->last());
    }

    /** How far a trip of these days is, by the clocks there. */
    public function stateAt(DateTimeImmutable $now, TimeZone $zone): AdventureState
    {
        $today = Day::of($now, $zone);

        return match (true) {
            $today->isBefore($this->first()) => AdventureState::Planned,
            $this->last()->isBefore($today) => AdventureState::Finished,
            default => AdventureState::Ongoing,
        };
    }

    public function has(Day $day): bool
    {
        return array_any($this->days, $day->equals(...));
    }

    public function in(TimeZone $zone): Span
    {
        return new Span($this->first()->in($zone)->from, $this->last()->in($zone)->to);
    }
}
