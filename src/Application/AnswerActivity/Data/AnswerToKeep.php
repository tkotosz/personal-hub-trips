<?php

declare(strict_types=1);

namespace App\Application\AnswerActivity\Data;

final readonly class AnswerToKeep
{
    public function __construct(public string $trail, public string $activityId, public bool $isPart)
    {
    }
}
