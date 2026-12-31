<?php

declare(strict_types=1);

namespace App\Application\TakeOffSite\Component;

use App\Application\FindAdventure;
use App\Application\TakeOffSite\Data\AdventureToHide;
use App\Domain\AdventureId;
use App\Domain\NoSuchAdventure;
use App\Domain\SitePages;

final readonly class TakeOff
{
    public function __construct(private FindAdventure $find, private SitePages $pages)
    {
    }

    public function __invoke(AdventureToHide $command): AdventureId|NoSuchAdventure
    {
        $id = $this->find->idOf($command->id);
        if ($id instanceof AdventureId) {
            $this->pages->takeOff($id);
        }

        return $id;
    }
}
