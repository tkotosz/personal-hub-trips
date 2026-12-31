<?php

declare(strict_types=1);

namespace App\Application;

use App\Domain\HubId;
use App\Domain\InvalidValue;
use App\Domain\TrailFiles;
use App\Domain\TrailLine;

/** The line of a trail, from the file an id is of. */
final readonly class ReadLine
{
    public function __construct(private TrailFiles $files)
    {
    }

    public function of(string $fileId): TrailLine|InvalidValue
    {
        $file = HubId::from($fileId, 'fileId');

        return $file instanceof InvalidValue ? $file : $this->files->line($file);
    }
}
