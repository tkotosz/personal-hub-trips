<?php

declare(strict_types=1);

namespace App\Domain;

/** The large pictures, files of the hub. */
interface Pictures
{
    /**
     * @return ?string its bytes, WebP; null when the file is gone
     * @throws SourceUnavailable
     */
    public function read(string $file): ?string;
}
