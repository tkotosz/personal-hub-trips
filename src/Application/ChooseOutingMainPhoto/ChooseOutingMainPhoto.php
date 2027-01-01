<?php

declare(strict_types=1);

namespace App\Application\ChooseOutingMainPhoto;

use App\Application\ChooseOutingMainPhoto\Component\MakeItMain;
use App\Application\ChooseOutingMainPhoto\Data\OutingMainPhoto;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner chooses the large photo of an outing. The cover of the trail is a choice of its own. */
final readonly class ChooseOutingMainPhoto
{
    /** @return Pipeline<OutingMainPhoto, Trail, InvalidValue|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OutingMainPhoto::class, 'Choose outing main photo')
            ->pipe(MakeItMain::class);
    }
}
