<?php

declare(strict_types=1);

namespace App\Tests\Application;

use App\Application\ShowTrip\Data\TripQuery;
use App\Application\ShowTrip\ReadModel\ShownDay;
use App\Application\ShowTrip\ReadModel\ShownPhoto;
use App\Application\ShowTrip\ReadModel\ShownTrip;
use App\Application\ShowTrip\ShowTrip;
use App\Domain\Trip;
use LogicException;
use Turnout\Pipelines;
use Webmozart\Assert\Assert;

/** The trip a scenario is about, the one made last, and its page. */
final class OpenTrip
{
    public ?Trip $trip = null;
    /** @var list<string> the ids of the photos on its page when the owner looked at it the last time */
    public array $seen = [];

    public function __construct(private readonly Pipelines $pipelines, private readonly LastResult $last)
    {
    }

    public function id(): string
    {
        return $this->trip()->id->asString();
    }

    public function trip(): Trip
    {
        return $this->trip ?? throw new LogicException('There is no trip in this scenario');
    }

    /** The day of a number, as 2026-05-01. */
    public function day(int $number): string
    {
        return ($this->trip()->period->days[$number - 1] ?? throw new LogicException("There is no day $number"))
            ->asString();
    }

    public function open(): void
    {
        $this->last->value = $this->pipelines->run(ShowTrip::class, new TripQuery($this->id()));
    }

    /** The owner looks at it, not only a test. */
    public function look(): void
    {
        $this->open();
        $this->seen = !$this->last->value instanceof ShownTrip ? [] : array_merge(...array_map(
            static fn (ShownDay $day): array => array_map(
                static fn (ShownPhoto $photo): string => $photo->photo->id->asString(),
                $day->photos,
            ),
            $this->last->value->days,
        ));
    }

    public function page(): ShownTrip
    {
        Assert::isInstanceOf($this->last->value, ShownTrip::class);

        return $this->last->value;
    }

    public function shownDay(int $number): ShownDay
    {
        return $this->page()->days[$number - 1] ?? throw new LogicException("There is no day $number");
    }

    /** The photo on the page that was taken at a time, such as 09:30 by the trip's clocks. */
    public function photoOf(string $time): ShownPhoto
    {
        foreach ($this->page()->days as $day) {
            foreach ($day->photos as $photo) {
                if ($this->timeOf($photo) === $time) {
                    return $photo;
                }
            }
        }

        throw new LogicException("There is no photo of $time on the page");
    }

    public function timeOf(ShownPhoto $photo): string
    {
        return $photo->photo->takenAt->setTimezone($this->trip()->zone->zone())->format('H:i');
    }
}
