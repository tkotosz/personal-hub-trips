<?php

declare(strict_types=1);

namespace App\Application\ChangeTrail\Component;

use App\Application\ChangeTrail\Data\TrailChange;
use App\Application\FindTrail;
use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\Name;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use App\Domain\Words;

/** All of the change, or nothing of it. */
final readonly class ApplyChange
{
    private const int LONGEST_METERS = 20_000_000;

    public function __construct(private FindTrail $find)
    {
    }

    public function __invoke(TrailChange $change): Trail|InvalidValue|NoSuchTrail
    {
        return $this->find->change(
            $change->id,
            static fn (Trail $trail): Trail|InvalidValue => self::changed($trail, $change),
        );
    }

    private static function changed(Trail $trail, TrailChange $change): Trail|InvalidValue
    {
        $name = $change->name === null ? $trail->name : Name::from($change->name);
        if ($name instanceof InvalidValue) {
            return $name;
        }
        $text = $change->text === null ? $trail->text : Words::from($change->text, 'text');
        if ($text instanceof InvalidValue) {
            return $text;
        }
        $meters = $change->officialMeters ?? $trail->officialMeters ?? 0;
        if ($meters < 0 || $meters > self::LONGEST_METERS) {
            return new InvalidValue('officialMeters', 'INVALID', 'A trail is up to 20,000 km long.');
        }
        $changed = $trail->named($name)->told($text)->officially($meters === 0 ? null : $meters);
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
