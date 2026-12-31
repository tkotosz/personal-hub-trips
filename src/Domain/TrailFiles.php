<?php

declare(strict_types=1);

namespace App\Domain;

/** The files trails are made from: GPX, each track a stage, each waypoint a stamping point. */
interface TrailFiles
{
    /**
     * @return TrailLine|InvalidValue an error names the input's `fileId`
     * @throws SourceUnavailable
     */
    public function line(HubId $file): TrailLine|InvalidValue;
}
