<?php

declare(strict_types=1);

namespace App\Application\DrawTrail\Component;

use App\Application\DrawTrail\Data\TrailToDraw;
use App\Application\FindTrail;
use App\Application\ReadLine;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use App\Domain\Trails;

/** What was done of the trail is measured on the new line from then on: the outings stay. */
final readonly class GiveItALine
{
    public function __construct(private FindTrail $find, private ReadLine $read, private Trails $trails)
    {
    }

    public function __invoke(TrailToDraw $command): Trail|InvalidValue|NoSuchTrail
    {
        $trail = $this->find->by($command->trail);
        if ($trail instanceof NoSuchTrail) {
            return $trail;
        }
        $line = $this->read->of($command->fileId);
        if ($line instanceof InvalidValue) {
            return $line;
        }
        $this->trails->draw($trail->id, $line);

        // unchanged but for its line, which visitors of the owner's site see at once too
        return $this->find->change($command->trail, static fn (Trail $trail): Trail => $trail);
    }
}
