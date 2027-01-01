<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use DateTimeImmutable;

/**
 * All that the owner's site says of a trip that is still to come: each field is named here on purpose. Never a day, a
 * line, a place for the night, a ticket or a person.
 */
final readonly class PublicPlan
{
    /** Its length is said roughly: to ten kilometers. */
    private const int ROUGHLY_METERS = 10_000;

    /**
     * @param string $month such as 2026-06
     * @param DateTimeImmutable $beginsAt from then on nothing is said of it. Not said itself
     */
    public function __construct(
        public string $name,
        public ?string $summary,
        public string $month,
        public int $distanceMeters,
        public DateTimeImmutable $beginsAt,
    ) {
    }

    /** @return ?self null unless the owner said it may be there */
    public static function of(PlannedTrip $trip): ?self
    {
        if ($trip->head?->fields['isOnSite'] !== true) {
            return null;
        }
        $meters = (int) round($trip->meters() / self::ROUGHLY_METERS) * self::ROUGHLY_METERS;

        return new self(
            $trip->name->asString(),
            $trip->head->fields['summary'],
            substr($trip->period->first()->asString(), 0, 7),
            $trip->meters() > 0 ? max(self::ROUGHLY_METERS, $meters) : 0,
            $trip->period->first()->in($trip->zone)->from,
        );
    }
}
