<?php

declare(strict_types=1);

namespace App\Domain;

/** A ride, or rides on days in a row, around a lake: what was decided about it. */
final readonly class Lap
{
    /**
     * @param list<HubId> $activities at least one, in the order they were ridden
     * @param bool $isLap false: the owner said that it was none. Its rides are not found again
     * @param bool $isByHand whether the owner added it: the hub did not find it
     * @param Words $title none: it has the name of its first ride
     * @param Words $notFastest why it does not count as the fastest; none: it may be
     * @param ?PickedPhotos $photos those the owner chose; null: none
     */
    public function __construct(
        public Uuid $id,
        public array $activities,
        public bool $isLap,
        public bool $isByHand,
        public Words $title,
        public Words $notFastest,
        public ?PickedPhotos $photos,
    ) {
    }

    /**
     * One nothing was said about yet.
     *
     * @param list<HubId> $activities at least one, in the order they were ridden
     */
    public static function of(Uuid $id, array $activities, bool $isByHand): self
    {
        return new self($id, $activities, true, $isByHand, Words::none(), Words::none(), null);
    }

    /** Whether the hub found it and the owner said nothing about it: it may be found anew. */
    public function isUntouched(): bool
    {
        return $this->isLap && !$this->isByHand && $this->title->isNone() && $this->notFastest->isNone()
            && $this->photos === null;
    }

    /** @param list<HubId> $activities in the order they were ridden */
    public function isOf(array $activities): bool
    {
        return array_map(static fn (HubId $id): string => $id->asString(), $this->activities)
            === array_map(static fn (HubId $id): string => $id->asString(), $activities);
    }

    public function said(bool $isLap): self
    {
        return clone($this, ['isLap' => $isLap]);
    }

    public function titled(Words $title): self
    {
        return clone($this, ['title' => $title]);
    }

    /** @param Words $why none: it may be the fastest again */
    public function notTheFastest(Words $why): self
    {
        return clone($this, ['notFastest' => $why]);
    }

    /** @param ?PickedPhotos $photos null: none */
    public function showing(?PickedPhotos $photos): self
    {
        return clone($this, ['photos' => $photos]);
    }
}
