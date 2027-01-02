<?php

declare(strict_types=1);

namespace App\Domain\Plan;

/** A place as a GPX file has it: where it really is. What is worked out from the way is not in it. */
final readonly class GpxPlace
{
    /**
     * @param ?array{latitude: float, longitude: float, meters: ?float} $turnoff where one leaves the way for it, when
     *     that is not the nearest point, and how far it is from there
     * @param bool $isElsewhere whether it is not on the way
     */
    public function __construct(
        public PlaceKind $kind,
        public string $name,
        public float $latitude,
        public float $longitude,
        public string $note = '',
        public string $opening = '',
        public string $url = '',
        public ?array $turnoff = null,
        public bool $isElsewhere = false,
    ) {
    }

    public function equals(self $other): bool
    {
        return get_object_vars($this) === get_object_vars($other);
    }

    /** @return array{float, float} where the way is left for it, as far as the file says: latitude and longitude */
    public function leftFor(): array
    {
        return [$this->turnoff['latitude'] ?? $this->latitude, $this->turnoff['longitude'] ?? $this->longitude];
    }

    /** @return ?float how far it is from where the way is left for it; null when that is the nearest point */
    public function metersFromTurnoff(): ?float
    {
        if ($this->turnoff === null) {
            return null;
        }

        return $this->turnoff['meters'] ?? MeasuredWay::meters(
            [$this->turnoff['latitude'], $this->turnoff['longitude']],
            [$this->latitude, $this->longitude],
        );
    }
}
