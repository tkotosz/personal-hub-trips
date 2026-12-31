<?php

declare(strict_types=1);

namespace App\Domain;

/** A file that is there, in a folder this service may not read. */
final class FileNotForUs extends SourceUnavailable
{
    public function __construct()
    {
        parent::__construct('The service files does not let this service read the file.');
    }
}
