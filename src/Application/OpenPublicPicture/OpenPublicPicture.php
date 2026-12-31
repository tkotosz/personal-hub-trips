<?php

declare(strict_types=1);

namespace App\Application\OpenPublicPicture;

use App\Application\OpenPublicPicture\Component\ReadPicture;
use App\Application\OpenPublicPicture\Data\OpenedPicture;
use App\Application\OpenPublicPicture\Data\PublicPictureQuery;
use App\Domain\NoSuchPage;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a visitor sees a picture of the owner's site. Only those on its pages can be had. */
final readonly class OpenPublicPicture
{
    /** @return Pipeline<PublicPictureQuery, OpenedPicture, NoSuchPage|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(PublicPictureQuery::class, 'Open public picture')
            ->pipe(ReadPicture::class);
    }
}
