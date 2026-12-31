<?php

declare(strict_types=1);

namespace App\Application\NoteOuting\Component;

use App\Application\FindOuting;
use App\Application\FindTrail;
use App\Application\NoteOuting\Data\OutingNote;
use App\Domain\InvalidValue;
use App\Domain\NoSuchTrail;
use App\Domain\Trail;
use App\Domain\Words;

final readonly class WriteNote
{
    public function __construct(private FindTrail $find)
    {
    }

    public function __invoke(OutingNote $command): Trail|InvalidValue|NoSuchTrail
    {
        $note = Words::from($command->note, 'note');
        if ($note instanceof InvalidValue) {
            return $note;
        }

        return $this->find->change($command->trail, static function (Trail $trail) use ($command, $note) {
            $outing = FindOuting::of($trail, $command->activityId);

            return $outing instanceof InvalidValue ? $outing : $trail->answered($outing->noted($note));
        });
    }
}
