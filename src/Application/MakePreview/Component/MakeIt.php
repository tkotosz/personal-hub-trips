<?php

declare(strict_types=1);

namespace App\Application\MakePreview\Component;

use App\Application\MakePreview\Data\PreviewMade;
use App\Application\MakePreview\Error\NoPreviewOfIt;
use App\Domain\Cover;
use App\Domain\Files;
use App\Domain\PreviewMaker;
use App\Domain\Previews;

final readonly class MakeIt
{
    public function __construct(private Files $files, private PreviewMaker $maker, private Previews $previews)
    {
    }

    public function __invoke(Cover $cover): PreviewMade|NoPreviewOfIt
    {
        $large = $this->files->read($cover->file);
        $jpeg = $large === null ? null : $this->maker->make($large);
        if ($jpeg === null) {
            return new NoPreviewOfIt();
        }
        $this->previews->put($cover, $jpeg);

        return new PreviewMade();
    }
}
