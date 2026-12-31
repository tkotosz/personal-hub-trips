<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * The photos of a day, or of an outing on a trail, that are on the page: the owner's choice, or the hub's suggestion
 * until they choose.
 */
final readonly class PickedPhotos
{
    /** As many large pictures as the service photos makes at once. */
    public const int MOST = 50;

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
     */
    public static function areDue(?self $picked, int $photos): bool
    {
        return match (true) {
            $picked === null => $photos > 0,
            $picked->isChosen() => false,
            default => $picked->suggestedFrom !== $photos,
        };
    }

    public function isChosen(): bool
    {
        return $this->suggestedFrom === null;
    }
}
