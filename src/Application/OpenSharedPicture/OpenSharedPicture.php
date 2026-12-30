<?php

declare(strict_types=1);

namespace App\Application\OpenSharedPicture;

use App\Application\OpenSharedPicture\Component\ReadPicture;
use App\Application\OpenSharedPicture\Data\SharedPicture;
use App\Application\OpenSharedPicture\Data\SharedPictureQuery;
use App\Domain\NoSuchTrip;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: a guest sees a photo of a shared trip large. Only those on its page can be had. */
final readonly class OpenSharedPicture
{
    /** @return Pipeline<SharedPictureQuery, SharedPicture, NoSuchTrip|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(SharedPictureQuery::class, 'Open shared picture')
            ->pipe(ReadPicture::class);
    }
}
