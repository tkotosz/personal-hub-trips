<?php

declare(strict_types=1);

namespace App\Application\AnswerActivity;

use App\Application\AnswerActivity\Component\KeepAnswer;
use App\Application\AnswerActivity\Data\AnswerToKeep;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use Turnout\Pipeline\BrokenPipe;
use Turnout\Pipeline\Pipeline;

/** The use case: the owner says whether an activity is part of a trail. */
final readonly class AnswerActivity
{
    /** @return Pipeline<AnswerToKeep, Trail, InvalidValue|NoSuchTrail|BrokenPipe> */
    public function __invoke(): Pipeline
    {
        return Pipeline::for(AnswerToKeep::class, 'Answer activity')
            ->pipe(KeepAnswer::class);
    }
}
