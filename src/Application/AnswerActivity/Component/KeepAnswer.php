<?php

declare(strict_types=1);

namespace App\Application\AnswerActivity\Component;

use App\Application\AnswerActivity\Data\AnswerToKeep;
use App\Application\FindActivity;
use App\Application\FindOuting;
use App\Application\FindTrail;
use App\Domain\Activity;
use App\Domain\HubId;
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
        $activity = $this->idOf($command);
        if ($activity instanceof InvalidValue) {
            return $activity;
        }

        return $this->find->change($command->trail, static fn (Trail $trail): Trail => $trail->answered(
            $trail->answer($activity)?->said($command->isPart) ?? TrailAnswer::of($activity, $command->isPart),
        ));
    }

    /** An outing can be taken out without asking the service activities, also while it is down. */
    private function idOf(AnswerToKeep $command): HubId|InvalidValue
    {
        $trail = $command->isPart ? null : $this->find->by($command->trail);
        $outing = $trail instanceof Trail ? FindOuting::of($trail, $command->activityId) : null;
        if ($outing instanceof TrailAnswer) {
            return $outing->activity;
        }
        $activity = $this->activity->by($command->activityId);

        return $activity instanceof Activity ? $activity->id : $activity;
    }
}
