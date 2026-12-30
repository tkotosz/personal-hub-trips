<?php

declare(strict_types=1);

namespace App\Application\CaptionPhoto\Component;

use App\Application\CaptionPhoto\Data\CaptionToWrite;
use App\Application\FindTrip;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrip;
use App\Domain\Trip;
use App\Domain\Words;

final readonly class WriteCaption
{
    public function __construct(private FindTrip $find)
    {
    }

    public function __invoke(CaptionToWrite $command): Trip|InvalidValue|NoSuchTrip
    {
        $photo = HubId::from($command->photoId, 'photoId');
        if ($photo instanceof InvalidValue) {
            return $photo;
        }
        $caption = Words::line($command->caption, 'caption');
        if ($caption instanceof InvalidValue) {
            return $caption;
        }

        return $this->find->change($command->trip, static fn (Trip $trip): Trip|InvalidValue
            => $photo->isIn($trip->photos())
                ? $trip->captioned($photo, $caption)
                : new InvalidValue('photoId', 'NOT_SHOWN', 'This photo is not on the page.'));
    }
}
