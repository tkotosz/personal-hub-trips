<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A trip of one or more days: only what the owner decided about it. Its activities, their numbers and the photos
 * themselves are asked from the services that have them.
 */
final readonly class Trip
{
    /**
     * @param array<string, TripDay> $days those something was decided about, by their day; one the trip no longer
     *     has is kept, for when it has it again
     * @param array<string, Words> $captions by the photo's id; that of a photo no longer shown is kept too
     * @param list<HubId> $leftOut the activities that are not part of it
     */
    public function __construct(
        public Uuid $id,
        public Name $name,
        public Period $period,
        public TimeZone $zone,
        public Words $text,
        public DateTimeImmutable $createdAt,
        public ?HubId $cover = null,
        public array $days = [],
        public array $captions = [],
        public array $leftOut = [],
    ) {
    }

    public function day(Day $day): TripDay
    {
        return $this->days[$day->asString()] ?? TripDay::untouched($day);
    }

    /** Such a trip tells more: its times, and where along the way its photos were taken. */
    public function isOneDay(): bool
    {
        return count($this->period->days) === 1;
    }

    /** @return list<HubId> the photos on its page, the first day's first */
    public function photos(): array
    {
        return array_merge(...array_map(
            fn (Day $day): array => $this->day($day)->photos->photos ?? [],
            $this->period->days,
        ));
    }

    /** The one the owner chose while it is shown, else one from the middle of the trip. */
    public function coverPhoto(): ?HubId
    {
        $photos = $this->photos();

        return $this->cover?->isIn($photos) === true ? $this->cover : $photos[intdiv(count($photos), 2)] ?? null;
    }

    public function caption(HubId $photo): Words
    {
        return $this->captions[$photo->asString()] ?? Words::none();
    }

    public function named(Name $name): self
    {
        return $this->with(name: $name);
    }

    public function told(Words $text): self
    {
        return $this->with(text: $text);
    }

    /** In another time zone its days begin at other times: what was suggested for them is suggested again. */
    public function during(Period $period, TimeZone $zone): self
    {
        $days = $zone->equals($this->zone) ? $this->days : array_map(
            static fn (TripDay $day): TripDay => $day->photos?->isChosen() === false ? $day->showing(null) : $day,
            $this->days,
        );

        return $this->with(period: $period, zone: $zone, days: $days);
    }

    public function coveredBy(HubId $photo): self
    {
        return $this->with(cover: $photo);
    }

    public function withDay(TripDay $day): self
    {
        return $this->with(days: [...$this->days, $day->day->asString() => $day]);
    }

    /**
     * The suggested photos the owner saw are their choice from now on; those of a day it no longer has are not.
     *
     * @param list<string> $seen
     */
    public function withPhotosSeen(array $seen): self
    {
        $trip = $this;
        foreach ($this->period->days as $day) {
            $decided = $this->day($day);
            $trip = $decided->photos === null
                ? $trip
                : $trip->withDay($decided->showing($decided->photos->seen($seen)));
        }

        return $trip;
    }

    public function captioned(HubId $photo, Words $caption): self
    {
        $captions = $this->captions;
        unset($captions[$photo->asString()]);

        return $this->with(captions: $caption->isNone() ? $captions : [
            ...$captions,
            $photo->asString() => $caption,
        ]);
    }

    public function without(HubId $activity): self
    {
        return $activity->isIn($this->leftOut) ? $this : $this->with(leftOut: [...$this->leftOut, $activity]);
    }

    public function withAgain(HubId $activity): self
    {
        return $this->with(leftOut: array_values(array_filter(
            $this->leftOut,
            static fn (HubId $id): bool => !$id->equals($activity),
        )));
    }

    /**
     * @param ?array<string, TripDay> $days
     * @param ?array<string, Words> $captions
     * @param ?list<HubId> $leftOut
     */
    private function with(
        ?Name $name = null,
        ?Period $period = null,
        ?TimeZone $zone = null,
        ?Words $text = null,
        ?HubId $cover = null,
        ?array $days = null,
        ?array $captions = null,
        ?array $leftOut = null,
    ): self {
        return new self(
            $this->id,
            $name ?? $this->name,
            $period ?? $this->period,
            $zone ?? $this->zone,
            $text ?? $this->text,
            $this->createdAt,
            $cover ?? $this->cover,
            $days ?? $this->days,
            $captions ?? $this->captions,
            $leftOut ?? $this->leftOut,
        );
    }
}
