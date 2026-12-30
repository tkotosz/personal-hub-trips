<?php

declare(strict_types=1);

namespace App\Application\ChangeDay\Component;

use App\Application\ChangeDay\Data\DayChange;
use App\Application\FindDay;
use App\Application\FindTrip;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use App\Domain\Words;

/** All of the change, or nothing of it. */
final readonly class ApplyChange
{
    public function __construct(private FindTrip $find)
    {
    }

    public function __invoke(DayChange $change): Trip|InvalidValue|NoSuchTrip
    {
        return $this->find->change(
            $change->trip,
            static fn (Trip $trip): Trip|InvalidValue => self::changed($trip, $change),
        );
    }

    private static function changed(Trip $trip, DayChange $change): Trip|InvalidValue
    {
        $day = FindDay::of($trip, $change->day);
        if ($day instanceof InvalidValue) {
            return $day;
        }
        $decided = $trip->day($day);
        $title = $change->title === null ? $decided->title : Words::line($change->title, 'title');
        if ($title instanceof InvalidValue) {
            return $title;
        }
        $note = $change->note === null ? $decided->note : Words::from($change->note, 'note');

        return $note instanceof InvalidValue ? $note : $trip->withDay($decided->called($title)->noted($note));
    }
}
