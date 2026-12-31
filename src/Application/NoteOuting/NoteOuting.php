<?php

declare(strict_types=1);

namespace App\Application\NoteOuting;

use App\Application\NoteOuting\Component\WriteNote;
use App\Application\NoteOuting\Data\OutingNote;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner writes something about an outing on a trail. */
final readonly class NoteOuting
{
    /** @return Pipeline<OutingNote, Trail, InvalidValue|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(OutingNote::class, 'Note outing')
            ->pipe(WriteNote::class);
    }
}
