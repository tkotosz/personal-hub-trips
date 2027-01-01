<?php

declare(strict_types=1);

namespace App\Domain;

/** What the owner said about one activity and a trail, and what they decided about it. */
final readonly class TrailAnswer
{
    private function __construct(
        public HubId $activity,
        /** Whether it is one of the trail's outings. What was written about one that no longer is, is kept. */
        public bool $isPart,
        public Words $note,
        /** Null: none were suggested yet. */
        public ?PickedPhotos $photos,
        /** The large one, chosen by the owner. Kept while it is not among the photos, for when it is again. */
        public ?HubId $mainPhoto,
    ) {
    }

    public static function of(HubId $activity, bool $isPart): self
    {
        return new self($activity, $isPart, Words::none(), null, null);
    }

    public static function fromStore(
        HubId $activity,
        bool $isPart,
        Words $note,
        ?PickedPhotos $photos,
        ?HubId $mainPhoto,
    ): self {
        return new self($activity, $isPart, $note, $photos, $mainPhoto);
    }

    public function said(bool $isPart): self
    {
        return new self($this->activity, $isPart, $this->note, $this->photos, $this->mainPhoto);
    }

    public function noted(Words $note): self
    {
        return new self($this->activity, $this->isPart, $note, $this->photos, $this->mainPhoto);
    }

    public function showing(PickedPhotos $photos): self
    {
        return new self($this->activity, $this->isPart, $this->note, $photos, $this->mainPhoto);
    }

    /** @param ?HubId $photo null: the choice is taken back */
    public function withMainPhoto(?HubId $photo): self
    {
        return new self($this->activity, $this->isPart, $this->note, $this->photos, $photo);
    }
}
