<?php

declare(strict_types=1);

namespace App\Domain;

/** The photos of a day that are on the trip's page: the owner's choice, or the hub's suggestion until they choose. */
final readonly class PickedPhotos
{
    /** As many large pictures as the service photos makes at once. */
    public const int MOST = 50;

    /**
     * @param list<HubId> $photos
     * @param ?int $suggestedFrom how many photos the day had when this was suggested; null for the owner's choice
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
            : new InvalidValue('photoIds', 'TOO_MANY', sprintf('A day shows at most %d photos.', self::MOST));
    }

    /** @param list<HubId> $photos */
    public static function suggested(array $photos, int $from): self
    {
        return new self($photos, $from);
    }

    public function isChosen(): bool
    {
        return $this->suggestedFrom === null;
    }
}
