<?php

declare(strict_types=1);

namespace App\Application\RemoveTrail\Component;

use App\Application\FindTrail;
use App\Application\RemoveTrail\Data\RemovedTrail;
use App\Application\RemoveTrail\Data\TrailToRemove;
use App\Domain\NoSuchTrail;
use App\Domain\Trails;

final readonly class ForgetTrail
{
    public function __construct(private FindTrail $find, private Trails $trails)
    {
    }

    public function __invoke(TrailToRemove $command): RemovedTrail|NoSuchTrail
    {
        $trail = $this->find->by($command->id);
        if ($trail instanceof NoSuchTrail) {
            return $trail;
        }
        $this->trails->remove($trail->id);

        return new RemovedTrail($trail->id);
    }
}
