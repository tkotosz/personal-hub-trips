<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The photos of a day, or of an outing on a trail, that are on the page: the owner's choice, or the hub's suggestion
 * until they choose.
 */
final readonly class PickedPhotos
{
    /** More than a day needs: it only keeps a page from growing without end. */
    public const int MOST = 200;

    /**
     * @param list<HubId> $photos
     * @param ?int $suggestedFrom how many photos there were when this was suggested; null for the owner's choice
     */
    private function __construct(public array $photos, public ?int $suggestedFrom)
    {
    }

    /** @param list<HubId> $photos */
    public static function chosen(array $photos): self|InvalidValue
    {
        $once = [];
        foreach ($photos as $photo) {
            $once[$photo->asString()] = $photo;
        }

        return count($once) <= self::MOST
            ? new self(array_values($once), null)
            : new InvalidValue('photoIds', 'TOO_MANY', sprintf('At most %d photos are shown.', self::MOST));
    }

    /**
     * Those of a suggestion the owner saw are their choice from now on. It stays a suggestion when they saw none of it,
     * and what they chose before stays as it is.
     *
     * @param list<string> $seen
     */
    public function seen(array $seen): self
    {
        $ids = array_fill_keys($seen, true);
        $photos = $this->isChosen() ? [] : array_values(array_filter(
            $this->photos,
            static fn (HubId $photo): bool => isset($ids[$photo->asString()]),
        ));

        return $photos === [] ? $this : new self($photos, null);
    }

    /**
     * The owner's choice of fewer of these, in the same order.
     *
     * @param list<string> $ids
     * @return ?self null when it is not only that: another photo is among them, or none was taken away
     */
    public function fewer(array $ids): ?self
    {
        $left = array_values(array_filter(
            $this->photos,
            static fn (HubId $photo): bool => in_array($photo->asString(), $ids, true),
        ));
        $isOnlyThat = count($left) === count(array_unique($ids)) && count($left) < count($this->photos);

        return $isOnlyThat ? new self($left, null) : null;
    }

    /** @param list<HubId> $photos */
    public static function suggested(array $photos, int $from): self
    {
        return new self($photos, $from);
    }

    /**
     * Whether the hub suggests some: the owner chose none, and there are others than at the last time.
     *
     * @param ?self $picked null: none were suggested yet
     * @param int $photos how many there are
     * @param list<string> $seen those the owner is about to choose: a suggestion with one of them stays
     */
    public static function areDue(?self $picked, int $photos, array $seen = []): bool
    {
        return match (true) {
            $picked === null => $photos > 0,
            $picked->isChosen() => false,
            default => $picked->suggestedFrom !== $photos && !$picked->seen($seen)->isChosen(),
        };
    }

    public function isChosen(): bool
    {
        return $this->suggestedFrom === null;
    }
}
