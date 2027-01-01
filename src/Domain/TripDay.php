<?php

declare(strict_types=1);

namespace App\Domain;

/** What the owner decided about one day of a trip. */
final readonly class TripDay
{
    private function __construct(
        public Day $day,
        /** Empty: the day is called as its longest activity. */
        public Words $title,
        public Words $note,
        /** Null: none were suggested yet. */
        public ?PickedPhotos $photos,
    ) {
    }

    public static function untouched(Day $day): self
    {
        return new self($day, Words::none(), Words::none(), null);
    }

    public static function fromStore(Day $day, Words $title, Words $note, ?PickedPhotos $photos): self
    {
        return new self($day, $title, $note, $photos);
    }

    public function called(Words $title): self
    {
        return new self($this->day, $title, $this->note, $this->photos);
    }

    public function noted(Words $note): self
    {
        return new self($this->day, $this->title, $note, $this->photos);
    }

    public function showing(?PickedPhotos $photos): self
    {
        return new self($this->day, $this->title, $this->note, $photos);
    }

    /**
     * Whether the hub suggests photos for it: the owner chose none, and there are others than at the last time.
     *
     * @param list<string> $seen those the owner is about to choose: a suggestion with one of them stays
     */
    public function wantsSuggestion(int $photos, array $seen = []): bool
    {
        return PickedPhotos::areDue($this->photos, $photos, $seen);
    }
}
