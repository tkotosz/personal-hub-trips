<?php

declare(strict_types=1);

namespace App\Domain;

use RuntimeException;

/** What makes a preview of a picture. */
interface PreviewMaker
{
    /** What the places that show links ask for, in pixels. */
    public const int WIDTH = 1200;
    public const int HEIGHT = 630;
    /** In bytes: some of them show no larger one. */
    public const int MOST = 300_000;

    /**
     * @param string $picture the bytes of its file
     * @return ?string a JPEG of that size, cut out of the middle and never stretched; null when none can be made of it
     * @throws RuntimeException the tool is not there
     */
    public function make(string $picture): ?string;
}
