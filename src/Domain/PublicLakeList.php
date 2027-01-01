<?php

declare(strict_types=1);

namespace App\Domain;

/** The list of the lakes, as visitors of the owner's site read it. */
final readonly class PublicLakeList
{
    /**
     * @param string $json as `SiteLakes` has it, each lake with its id
     * @param array<string, Slug> $pages where a lake's page is, by the lake's id; only of those with something on it
     */
    public function __construct(public string $json, public array $pages)
    {
    }
}
