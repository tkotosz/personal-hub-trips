<?php

declare(strict_types=1);

namespace App\Domain;

/** The files of the hub this service may read: the large pictures, and the lines of trails. */
interface Files
{
    /**
     * @return ?string its bytes; null when there is no such file
     * @throws FileNotForUs
     * @throws SourceUnavailable
     */
    public function read(string $file): ?string;
}
