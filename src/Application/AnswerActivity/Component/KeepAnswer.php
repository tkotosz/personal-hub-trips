<?php

declare(strict_types=1);

namespace App\Application\AnswerActivity\Component;

use App\Application\AnswerActivity\Data\AnswerToKeep;
use App\Application\FindActivity;
use App\Application\FindTrail;
use App\Domain\Activity;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use App\Domain\TrailAnswer;

/** What was written about an activity stays when the owner takes it out, for when it is part of the trail again. */
final readonly class KeepAnswer
{
    public function __construct(private FindTrail $find, private FindActivity $activity)
    {
    }

    public function __invoke(AnswerToKeep $command): Trail|InvalidValue|NoSuchTrail
    {
        $activity = $this->activity->by($command->activityId);
        if (!$activity instanceof Activity) {
            return $activity;
        }

        return $this->find->change($command->trail, static fn (Trail $trail): Trail => $trail->answered(
            $trail->answer($activity->id)?->said($command->isPart)
                ?? TrailAnswer::of($activity->id, $command->isPart),
        ));
    }
}
