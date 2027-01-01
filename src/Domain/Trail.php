<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

/**
 * A long trail done in many outings: what the owner decided about it. Where it goes is its line (`TrailLine`), kept
 * beside it; how far it is, is measured (`TrailProgress`).
 */
final readonly class Trail
{
    /**
     * @param ?int $officialMeters how long those who made it say it is
     * @param array<string, TrailAnswer> $answers by the activity's id
     */
    public function __construct(
        public Uuid $id,
        public Name $name,
        public TrailKind $kind,
        public TimeZone $zone,
        public Words $text,
        public ?int $officialMeters,
        public DateTimeImmutable $createdAt,
        public ?HubId $cover = null,
        public array $answers = [],
    ) {
    }

    public function answer(HubId $activity): ?TrailAnswer
    {
        return $this->answers[$activity->asString()] ?? null;
    }

    public function has(HubId $activity): bool
    {
        return $this->answer($activity)?->isPart === true;
    }

    /** @return list<TrailAnswer> about the activities that are part of it */
    public function outings(): array
    {
        return array_values(array_filter($this->answers, static fn (TrailAnswer $answer): bool => $answer->isPart));
    }

    /** @param list<Activity> $activities without what was said about any other one: those are gone */
    public function onlyWith(array $activities): self
    {
        $there = [];
        foreach ($activities as $activity) {
            $there[$activity->id->asString()] = true;
        }

        return new self(
            $this->id,
            $this->name,
            $this->kind,
            $this->zone,
            $this->text,
            $this->officialMeters,
            $this->createdAt,
            $this->cover,
            array_intersect_key($this->answers, $there),
        );
    }

    /** @return list<HubId> the photos on its page */
    public function photos(): array
    {
        return array_merge(...array_map(
            static fn (TrailAnswer $answer): array => $answer->photos->photos ?? [],
            $this->outings(),
        ));
    }

    /** The one the owner chose while it is shown, else one of the others. */
    public function coverPhoto(): ?HubId
    {
        $photos = $this->photos();

        return $this->cover?->isIn($photos) === true ? $this->cover : $photos[intdiv(count($photos), 2)] ?? null;
    }

    public function named(Name $name): self
    {
        return $this->with(name: $name);
    }

    public function told(Words $text): self
    {
        return $this->with(text: $text);
    }

    public function coveredBy(HubId $photo): self
    {
        return $this->with(cover: $photo);
    }

    /** @param ?int $meters null: they do not say */
    public function officially(?int $meters): self
    {
        return new self(
            $this->id,
            $this->name,
            $this->kind,
            $this->zone,
            $this->text,
            $meters,
            $this->createdAt,
            $this->cover,
            $this->answers,
        );
    }

    private function with(
        ?Name $name = null,
        ?Words $text = null,
        ?HubId $cover = null,
        ?TrailAnswer $answer = null,
    ): self {
        $answers = $this->answers;
        if ($answer !== null) {
            $answers[$answer->activity->asString()] = $answer;
            ksort($answers);
        }

        return new self(
            $this->id,
            $name ?? $this->name,
            $this->kind,
            $this->zone,
            $text ?? $this->text,
            $this->officialMeters,
            $this->createdAt,
            $cover ?? $this->cover,
            $answers,
        );
    }

    /**
     * The suggested photos the owner saw are their choice from now on.
     *
     * @param list<string> $seen
     */
    public function withPhotosSeen(array $seen): self
    {
        $trail = $this;
        foreach ($this->outings() as $outing) {
            $trail = $outing->photos === null
                ? $trail
                : $trail->answered($outing->showing($outing->photos->seen($seen)));
        }

        return $trail;
    }

    public function answered(TrailAnswer $answer): self
    {
        return $this->with(answer: $answer);
    }
}
