<?php

declare(strict_types=1);

namespace App\Application\CreateTrail\Data;

use App\Domain\TrailKind;

final readonly class TrailToCreate
{
    /** @param string $fileId the file with its line, in the hub's files */
    public function __construct(
        public string $name,
        public TrailKind $kind,
        public string $timeZone,
        public string $fileId,
    ) {
    }
}
