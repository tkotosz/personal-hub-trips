<?php

declare(strict_types=1);

namespace App\Application\FillPlan\Component;

use App\Application\CheckPeriod;
use App\Application\FillPlan\Data\FilledTrip;
use App\Application\FillPlan\Data\PlanToFill;
use App\Application\FindPlan;
use App\Application\ReadPlan;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\NoSuchTrip;
use App\Domain\Period;
use App\Domain\Plan\Given;
use App\Domain\Plan\GivenFiles;
use App\Domain\Plan\PlanDay;
use App\Domain\Plan\PlanMistakes;
use App\Domain\Plan\TripPlan;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\Trips;
use App\Domain\Uuid;
use App\Domain\Words;
use Psr\Clock\ClockInterface;

/** All of the document, or nothing of it. */
final readonly class FillIt
{
    public function __construct(
        private FindPlan $find,
        private Trips $trips,
        private ReadPlan $read,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(PlanToFill $command): Trip|PlanMistakes|NoSuchTrip
    {
        if ($command->trip === null) {
            return $this->make($command->document);
        }

        return $this->find->changeAsGiven(
            $command->trip,
            fn (Trip $trip, TripPlan $plan, GivenFiles $files): TripPlan|PlanMistakes => $plan->isNew || $command->again
                ? Given::from($command->document, function (Given $given) use ($trip, $plan, $files): TripPlan {
                    $given->one('trip', static fn (Given $given) => self::checkIsSame($given, $trip));

                    return $this->plan($given, $plan, count($trip->period->days), $files);
                })
                : PlanMistakes::one([], 'PLANNED', 'The trip is planned already: change its plan with --again.'),
        );
    }

    private function make(mixed $document): Trip|PlanMistakes
    {
        $id = $this->trips->nextId();
        $files = $this->find->givenFiles();
        $read = fn (Given $given): ?FilledTrip => $this->filled($given, $id, $files);

        $made = Given::from($document, $read);
        $mistakes = $made instanceof FilledTrip ? $files->put($id, $made->plan) : $made;
        // again: the new files have their ids now
        $made = $mistakes ?? Given::from($document, $read);
        if ($made instanceof FilledTrip) {
            $this->trips->add($made->trip, $made->plan);

            return $made->trip;
        }

        return $made;
    }

    private function filled(Given $given, Uuid $id, GivenFiles $files): ?FilledTrip
    {
        $trip = $given->has('trip')
            ? $given->one('trip', fn (Given $given): ?Trip => $this->trip($given, $id))
            : $given->missing('trip', null);
        $plan = $this->plan(
            $given,
            TripPlan::none(),
            $trip === null ? Period::LONGEST : count($trip->period->days),
            $files,
        );

        return $trip === null ? null : new FilledTrip($trip, $plan);
    }

    private function trip(Given $given, Uuid $id): ?Trip
    {
        $name = $given->string('name') ?? $given->missing('name', '');
        $from = $given->string('from') ?? $given->missing('from', '');
        $to = $given->string('to') ?? $given->missing('to', '');
        $zone = $given->string('timeZone') ?? $given->missing('timeZone', '');
        [$name, $period, $zone] = [Name::from($name), CheckPeriod::between($from, $to), TimeZone::from($zone)];
        foreach ([$name, $period, $zone] as $value) {
            if ($value instanceof InvalidValue && !$given->isWrong($value->field)) {
                $given->wrong($value->field, $value->code, $value->message);
            }
        }

        return $name instanceof Name && $period instanceof Period && $zone instanceof TimeZone
            ? new Trip($id, $name, $period, $zone, Words::none(), $this->clock->now())
            : null;
    }

    /** The numbers of the days count from the trip's first: what was written for another one does not fit. */
    private static function checkIsSame(Given $given, Trip $trip): bool
    {
        $is = [
            'name' => $trip->name->asString(),
            'from' => $trip->period->first()->asString(),
            'to' => $trip->period->last()->asString(),
            'timeZone' => $trip->zone->asString(),
        ];
        foreach ($is as $name => $value) {
            if (($given->string($name) ?? $value) !== $value) {
                $given->wrong($name, 'NOT_THE_TRIPS', "The trip that is there has \"$value\".");
            }
        }

        return true;
    }

    /** @param int $length how many days the trip has */
    private function plan(Given $given, TripPlan $plan, int $length, GivenFiles $files): TripPlan
    {
        $head = $given->one('plan', fn (Given $given) => $this->read->head($given, $plan->head, $length, $files));
        $days = $given->each('days', static fn (Given $given): PlanDay
            => PlanDay::read($given, $plan->day($given->numberOf('number', 1, $length)), $files));
        $given->apart('days', 'number', array_map(static fn (PlanDay $day): int => $day->number, $days));

        return array_reduce(
            $days,
            static fn (TripPlan $plan, PlanDay $day): TripPlan => $plan->withDay($day),
            $plan->under($head ?? $plan->head),
        );
    }
}
