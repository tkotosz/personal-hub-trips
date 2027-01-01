<?php

declare(strict_types=1);

namespace App\Domain;

/** The files of the hub: the large pictures this service may read, and what is in its own folder. */
interface Files
{
    /**
     * @return ?string its bytes; null when there is no such file
     * @throws FileNotForUs
     * @throws SourceUnavailable
     */
    public function read(string $file): ?string;

    /**
     * @return ?string what it is called, without its folder; null when there is no such file
     * @throws FileNotForUs
     * @throws SourceUnavailable
     */
    public function nameOf(string $file): ?string;

    /**
     * Makes a file. It never replaces one: something may still be using it.
     *
     * @param string $path its folder and name: trips/…/day-1.gpx
     * @return ?string its id, or that of the same file when it is there already; null when another one is there
     * @throws SourceUnavailable
     */
    public function put(string $path, string $bytes, string $mediaType): ?string;
}
