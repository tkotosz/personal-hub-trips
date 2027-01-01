<?php

declare(strict_types=1);

namespace App\Domain;

/** The cover of a page on the owner's site, with what its preview is made of. */
final readonly class Cover
{
    /**
     * @param string $name what visitors know it by
     * @param string $file its large picture in the hub's files
     */
    public function __construct(public string $name, public string $file)
    {
    }
}
