<?php

declare(strict_types=1);

namespace App\Application\ChangeTrip\Component;

use App\Application\ChangeTrip\Data\TripChange;
use App\Application\CheckPeriod;
use App\Application\FindTrip;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\TimeZone;
use App\Domain\Trip;
use App\Domain\TripName;
use App\Domain\Words;

/** All of the change, or nothing of it. */
final readonly class ApplyChange
{
    public function __construct(private FindTrip $find)
    {
    }

    public function __invoke(TripChange $change): Trip|InvalidValue|NoSuchTrip
    {
        return $this->find->change(
            $change->id,
            static fn (Trip $trip): Trip|InvalidValue => self::changed($trip, $change),
        );
    }

    private static function changed(Trip $trip, TripChange $change): Trip|InvalidValue
    {
        $name = $change->name === null ? $trip->name : TripName::from($change->name);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $period = CheckPeriod::between(
            $change->from ?? $trip->period->first()->asString(),
            $change->to ?? $trip->period->last()->asString(),
        );
        if ($period instanceof InvalidValue) {
            return $period;
        }
        $zone = $change->timeZone === null ? $trip->zone : TimeZone::from($change->timeZone);
        if ($zone instanceof InvalidValue) {
            return $zone;
        }
        $text = $change->text === null ? $trip->text : Words::from($change->text, 'text');
        if ($text instanceof InvalidValue) {
            return $text;
        }
        $changed = $trip->named($name)->during($period, $zone)->told($text);
        if ($change->coverPhotoId === null) {
            return $changed;
        }
        $cover = HubId::from($change->coverPhotoId, 'coverPhotoId');

        return match (true) {
            $cover instanceof InvalidValue => $cover,
            $cover->isIn($changed->photos()) => $changed->coveredBy($cover),
            default => new InvalidValue('coverPhotoId', 'NOT_SHOWN', 'The cover is one of the photos on the page.'),
        };
    }
}
