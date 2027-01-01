<?php

declare(strict_types=1);

namespace App\Application\OpenSharedClip\Data;

use App\Domain\ClipRange;

final readonly class SharedClipQuery
{
    /**
     * @param ?ClipRange $range null: all of it
     * @param bool $withBytes false: only how large it is
     */
    public function __construct(
        public string $address,
        public string $name,
        public ?ClipRange $range = null,
        public bool $withBytes = true,
    ) {
    }
}
