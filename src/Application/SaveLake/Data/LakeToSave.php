<?php

declare(strict_types=1);

namespace App\Application\SaveLake\Data;

/** Of a lake that is there, what is null stays as it is. */
final readonly class LakeToSave
{
    /**
     * @param ?string $id null: a new one, which needs a name, a length, a time zone and a file
     * @param ?string $text an empty one takes it away
     * @param ?string $fileId the file with its water, and the way suggested around it, in the hub's files
     * @param ?string $spotId the place to visit it is, in the service explore
     * @param ?bool $hasPage whether its laps are a thing of their own
     */
    public function __construct(
        public ?string $id,
        public ?string $name = null,
        public ?float $loopMeters = null,
        public ?string $timeZone = null,
        public ?string $text = null,
        public ?string $fileId = null,
        public ?string $spotId = null,
        public ?bool $hasPage = null,
    ) {
    }
}
