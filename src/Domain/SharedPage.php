<?php

declare(strict_types=1);

namespace App\Domain;

/** The copy of a trip's page that guests get: they never reach the services the trip comes from. */
final readonly class SharedPage
{
    /**
     * @param array<string, mixed> $content
     * @param array<string, string> $pictures the files of its large pictures, by the name guests know them by
     * @param array<string, string> $clips the files of the clips of its videos, by the same names
     * @param array<string, string> $files the GPX files of its plan, by the name guests know them by
     * @param ?list<mixed> $sights the sights of its plan with their pictures; null while no plan is shown
     */
    public function __construct(
        public array $content,
        public array $pictures,
        public array $clips = [],
        public array $files = [],
        public ?array $sights = null,
    ) {
    }
}
