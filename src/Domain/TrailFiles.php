<?php

declare(strict_types=1);

namespace App\Domain;

use App\Domain\Plan\DrawnWay;

/** The files trails and lakes are made from: GPX. */
interface TrailFiles
{
    /**
     * Each track is a stage, each waypoint a stamping point.
     *
     * @return TrailLine|InvalidValue an error names the input's `fileId`
     * @throws SourceUnavailable
     */
    public function line(HubId $file): TrailLine|InvalidValue;

    /**
     * The way of a planned day: all tracks of the file in a row, with or without names.
     *
     * @return DrawnWay|InvalidValue an error names the input's `fileId`
     * @throws SourceUnavailable
     */
    public function way(HubId $file): DrawnWay|InvalidValue;

    /**
     * The same, of a file that is not in the hub.
     *
     * @param string $gpx what is in it
     */
    public function wayIn(string $gpx): DrawnWay|InvalidValue;

    /**
     * The water of a lake (tracks named `shore`) and the way suggested around it (tracks named `way`).
     *
     * @return DrawnWater|InvalidValue an error names the input's `fileId`
     * @throws SourceUnavailable
     */
    public function lake(HubId $file): DrawnWater|InvalidValue;
}
