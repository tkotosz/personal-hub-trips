<?php

declare(strict_types=1);

namespace App\Application\RemoveLake\Component;

use App\Application\FindLake;
use App\Application\RemoveLake\Data\LakeToRemove;
use App\Application\RemoveLake\Data\RemovedLake;
use App\Domain\NoSuchLake;

final readonly class ForgetLake
{
    public function __construct(private FindLake $find)
    {
    }

    public function __invoke(LakeToRemove $command): RemovedLake|NoSuchLake
    {
        $lake = $this->find->by($command->id);
        if ($lake instanceof NoSuchLake) {
            return $lake;
        }
        $this->find->remove($lake);

        return new RemovedLake($lake->id);
    }
}
