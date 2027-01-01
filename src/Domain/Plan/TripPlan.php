<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/** Everything that is planned for a trip. */
final readonly class TripPlan
{
    /**
     * @param bool $isNew whether nothing was planned yet
     * @param array<int, PlanDay> $days those something is planned for, by their number; one the trip no longer has is
     *     kept, for when it has it again
     */
    public function __construct(public PlanHead $head, public array $days = [], public bool $isNew = false)
    {
    }

    public static function none(): self
    {
        return new self(PlanHead::none(), isNew: true);
    }

    public function day(int $number): PlanDay
    {
        return $this->days[$number] ?? PlanDay::none($number);
    }

    public function under(PlanHead $head): self
    {
        return new self($head, $this->days);
    }

    public function withDay(PlanDay $day): self
    {
        return new self($this->head, array_replace($this->days, [$day->number => $day]));
    }

    /**
     * Another version of a day, and those of other days that go with it. One of these that is not there is
     * passed over.
     *
     * @return ?self null when the day has no such version
     */
    public function choosing(int $number, int $version): ?self
    {
        $day = $this->day($number)->choosing($version);
        if ($day === null) {
            return null;
        }
        $plan = $this->withDay($day);
        foreach ($day->fields['versions'][$version]['goesWith'] ?? [] as $pairing) {
            $other = $plan->day($pairing['day'])->choosing($pairing['version']);
            $plan = $other === null ? $plan : $plan->withDay($other);
        }

        return $plan;
    }

    /** @return list<array{?string, string}> the name and the id of each file that belongs to it, twice when used twice */
    public function files(): array
    {
        $files = array_map(
            static fn (array $file): array => [$file['name'], $file['fileId']],
            $this->head->fields['files'],
        );
        foreach ($this->days as $day) {
            foreach ($day->routes() as $route) {
                if ($route['fileId'] !== null) {
                    $files[] = [$route['fileName'], $route['fileId']];
                }
            }
        }

        return $files;
    }
}
