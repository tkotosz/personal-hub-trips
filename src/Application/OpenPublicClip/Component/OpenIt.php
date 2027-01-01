<?php

declare(strict_types=1);

namespace App\Application\OpenPublicClip\Component;

use App\Application\OpenPublicClip\Data\PublicClipQuery;
use App\Domain\ClipPart;
use App\Domain\Clips;
use App\Domain\NoSuchPage;
use App\Domain\PastItsEnd;
use App\Domain\PublicPages;

final readonly class OpenIt
{
    public function __construct(private PublicPages $pages, private Clips $clips)
    {
    }

    public function __invoke(PublicClipQuery $query): ClipPart|PastItsEnd|NoSuchPage
    {
        $file = $this->pages->picture($query->name)?->clip;

        return ($file === null ? null : $this->clips->open($file, $query->range, $query->withBytes))
            ?? new NoSuchPage();
    }
}
